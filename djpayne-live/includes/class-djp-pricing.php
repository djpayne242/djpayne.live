<?php
if (!defined('ABSPATH')) exit;

/**
 * Server-side price calculation. The booking form shows the same math live (assets/booking.js),
 * but the invoice total is always recalculated here from the catalog.
 */
class DJP_Pricing {

	/** Event length in hours from "HH:MM" start/end (wraps past midnight), rounded up to 0.5. */
	/** Event length from real start/end date + time (events can end the next day or later). Falls back to times only. */
	public static function span($date, $start, $end_date, $end) {
		$ok = function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d); };
		$tm = function ($t) { return preg_match('/^\d{1,2}:\d{2}$/', (string) $t); };
		if ($ok($date) && $ok($end_date) && $tm($start) && $tm($end)) {
			$a = strtotime($date . ' ' . $start . ' UTC'); $b = strtotime($end_date . ' ' . $end . ' UTC');
			if ($b <= $a) return 0;
			return ceil((($b - $a) / 3600) * 2) / 2;
		}
		return self::hours($start, $end);
	}

	public static function hours($start, $end) {
		if (!preg_match('/^(\d{1,2}):(\d{2})$/', (string) $start, $a) || !preg_match('/^(\d{1,2}):(\d{2})$/', (string) $end, $b)) return 0;
		$s = (int) $a[1] * 60 + (int) $a[2];
		$e = (int) $b[1] * 60 + (int) $b[2];
		if ($e <= $s) $e += 1440;
		return ceil((($e - $s) / 60) * 2) / 2;
	}

	/**
	 * @param array $items   [['id'=>int,'qty'=>int,'hours'=>float|null], ...] catalog picks; 'hours' = customer-chosen hours for packages and hourly items
	 * @param float $hours   event hours
	 * @param array $opts    newclient(bool), custom(array of [label, qty, price]), discount_amount(float), tax(bool|null), deposit_pct(float|null)
	 */
	public static function quote($items, $hours, $opts = []) {
		$s = DJP_Settings::all();
		$hours = max(0, (float) $hours);
		$lines = [];
		$catalog = [];
		foreach (DJP_Catalog::items() as $c) $catalog[(int) $c['id']] = $c;
		$hasPackage = false;
		foreach ((array) $items as $pick) {
			$id = (int) ($pick['id'] ?? 0);
			if (!isset($catalog[$id])) continue;
			$c = $catalog[$id];
			if (isset($pick['price']) && is_numeric($pick['price'])) $c['price'] = max(0, round((float) $pick['price'], 2));
			if (isset($pick['xrate']) && is_numeric($pick['xrate'])) $c['extra_hour'] = max(0, round((float) $pick['xrate'], 2));
			$qty = max(1, min((int) ($pick['qty'] ?? 1), $c['max_qty']));
			// Hours chosen on the card (packages and hourly items); otherwise the event length.
			$picked = isset($pick['hours']) && $pick['hours'] !== '' && $pick['hours'] !== null ? self::clamp_hours($c, (float) $pick['hours']) : null;
			if ($c['kind'] === 'package') {
				if ($hasPackage) continue; // one package per booking
				$hasPackage = true;
				$ph = $picked !== null ? $picked : $hours;
				$lines[] = ['ref' => $id, 'label' => $c['title'], 'desc' => sprintf('Package · %s hrs included', self::num($c['included_hours'])), 'qty' => 1, 'unit' => (float) $c['price'], 'total' => (float) $c['price'], 'hours' => max($ph, (float) $c['included_hours'])];
				$extra = max(0, $ph - (float) $c['included_hours']);
				if ($extra > 0 && $c['extra_hour'] > 0) {
					$lines[] = ['ref' => $id, 'label' => 'Additional hours', 'desc' => sprintf('%s extra hrs @ %s', self::num($extra), djp_money($c['extra_hour'])), 'qty' => $extra, 'unit' => (float) $c['extra_hour'], 'total' => round($extra * $c['extra_hour'], 2)];
				}
			} elseif ($c['unit'] === 'hour') {
				$base = $picked !== null ? $picked : $hours;
				$h = max($base, (float) $c['min_hours'], 1);
				$desc = sprintf('%s hrs @ %s/hr', self::num($h), djp_money($c['price']));
				if ($h > $base && $base > 0) $desc .= sprintf(' (%s hr minimum)', self::num($c['min_hours']));
				$lines[] = ['ref' => $id, 'label' => $c['title'], 'desc' => $desc, 'qty' => $h, 'unit' => (float) $c['price'], 'total' => round($h * $c['price'], 2), 'hours' => $h];
			} else {
				$lines[] = ['ref' => $id, 'label' => $c['title'], 'desc' => $c['price_note'] ? ucfirst($c['price_note']) : '', 'qty' => $qty, 'unit' => (float) $c['price'], 'total' => round($qty * $c['price'], 2)];
			}
		}
		foreach ((array) ($opts['custom'] ?? []) as $cl) {
			$label = sanitize_text_field($cl['label'] ?? '');
			$price = (float) ($cl['price'] ?? 0);
			$qty = max(0.5, (float) ($cl['qty'] ?? 1));
			if ($label === '' || $price == 0) continue;
			$lines[] = ['ref' => 0, 'label' => $label, 'desc' => sanitize_text_field($cl['desc'] ?? ''), 'qty' => $qty, 'unit' => $price, 'total' => round($qty * $price, 2)];
		}

		$subtotal = round(array_sum(array_column($lines, 'total')), 2);
		$discounts = [];
		if (!empty($opts['newclient']) && $s['newclient_on'] && $s['newclient_pct'] > 0) {
			$discounts[] = ['label' => sprintf('New client discount (%s%%)', self::num($s['newclient_pct'])), 'amount' => round($subtotal * $s['newclient_pct'] / 100, 2)];
		}
		if (!empty($opts['discount_amount']) && (float) $opts['discount_amount'] > 0) {
			$discounts[] = ['label' => sanitize_text_field($opts['discount_label'] ?? 'Discount'), 'amount' => round((float) $opts['discount_amount'], 2)];
		}
		$discount = min($subtotal, round(array_sum(array_column($discounts, 'amount')), 2));
		$taxOn = array_key_exists('tax', $opts) && $opts['tax'] !== null ? (bool) $opts['tax'] : (bool) $s['tax_on'];
		$tax = $taxOn ? round(($subtotal - $discount) * $s['tax_pct'] / 100, 2) : 0;
		$total = round($subtotal - $discount + $tax, 2);
		$depPct = isset($opts['deposit_pct']) && $opts['deposit_pct'] !== null ? (float) $opts['deposit_pct'] : ($s['deposit_on'] ? (float) $s['deposit_pct'] : 100);
		$deposit = ($depPct > 0 && $depPct < 100) ? round($total * $depPct / 100, 2) : $total;

		return [
			'hours' => $hours, 'lines' => $lines, 'subtotal' => $subtotal, 'discounts' => $discounts, 'discount' => $discount,
			'tax_label' => $taxOn ? sprintf('%s (%s%%)', $s['tax_label'], self::num($s['tax_pct'])) : '', 'tax' => $tax,
			'total' => $total, 'deposit_pct' => $depPct, 'deposit' => $deposit,
		];
	}

	const MAX_HOURS = 24;

	/** Lowest hours a customer can pick for an item: packages start at their included hours, hourly items at their minimum (at least 1). */
	public static function min_hours($c) {
		return $c['kind'] === 'package' ? max(1, (float) $c['included_hours']) : max(1, (float) $c['min_hours']);
	}

	/** Whole hours only, between the item's minimum and 24. */
	public static function clamp_hours($c, $h) {
		return (float) max(self::min_hours($c), min(self::MAX_HOURS, round($h)));
	}

	public static function num($n) {
		$n = (float) $n;
		return floor($n) == $n ? (string) (int) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
	}
}

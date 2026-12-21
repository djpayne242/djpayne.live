<?php
/** @var array $b booking  @var array $s settings  @var string $logo  @var string $error */
if (!defined('ABSPATH')) exit;
$q = $b['quote'];
$e = $b['event'];
$c = $b['client'];
$status = $b['status'];
$canPay = $status !== 'cancelled' && $b['balance'] > 0;
$depositAvail = $canPay && $b['paid'] <= 0 && $q['deposit'] < $q['total'];
$fmtTime = function ($t) { return $t ? date_i18n('g:i A', strtotime('2000-01-01 ' . $t)) : ''; };
$justPaid = !empty($_GET['paid']);
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html('Invoice ' . $b['number'] . ' · ' . $s['business_name']); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anton&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url(DJP_URL . 'assets/invoice.css?v=' . DJP_VERSION); ?>">
</head>
<body class="djp-inv-body">
<div class="inv-top no-print">
	<a class="inv-back" href="<?php echo esc_url(home_url('/')); ?>">← <?php echo esc_html($s['business_name']); ?></a>
	<?php
	$djp_link = DJP_Bookings::invoice_url($b);
	$djp_txt = DJP_Messages::fill('{business} invoice {number} for {total}: {link}', DJP_Messages::vars($b));
	?>
	<div class="inv-share">
		<button type="button" class="inv-print" data-share>Share</button>
		<a class="inv-print" href="https://wa.me/?text=<?php echo rawurlencode($djp_txt); ?>" target="_blank" rel="noopener">WhatsApp</a>
		<a class="inv-print" href="sms:?&amp;body=<?php echo rawurlencode($djp_txt); ?>">Text</a>
		<a class="inv-print" href="mailto:?subject=<?php echo rawurlencode('Invoice ' . $b['number'] . ' — ' . $s['business_name']); ?>&amp;body=<?php echo rawurlencode($djp_txt); ?>">Email</a>
		<button type="button" class="inv-print inv-dl" onclick="window.print()">Download PDF</button>
	</div>
</div>
<script>
(function(){var b=document.querySelector('[data-share]');if(b)b.addEventListener('click',function(){var d={title:<?php echo wp_json_encode('Invoice ' . $b['number']); ?>,text:<?php echo wp_json_encode($djp_txt); ?>,url:<?php echo wp_json_encode($djp_link); ?>};if(navigator.share){navigator.share(d).catch(function(){});}else if(navigator.clipboard){navigator.clipboard.writeText(d.url).then(function(){b.textContent='Link copied';setTimeout(function(){b.textContent='Share';},2000);});}else{prompt('Copy this link:',d.url);}});
<?php if (!empty($_GET['print'])) : ?>window.addEventListener('load',function(){setTimeout(function(){window.print();},400);});<?php endif; ?>})();
</script>

<?php if ($justPaid && $status !== 'unpaid') : ?>
	<div class="inv-banner ok no-print"><strong>Payment received — thank you!</strong> A receipt has been emailed to <?php echo esc_html($c['email']); ?>. <?php echo $status === 'paid' ? 'Your invoice is paid in full.' : 'Your date is secured.'; ?></div>
<?php elseif ($justPaid) : ?>
	<div class="inv-banner wait no-print"><strong>We're confirming your payment.</strong> This page will update once the card processor confirms it — refresh in a minute.</div>
<?php endif; ?>
<?php if ($error) : ?><div class="inv-banner err no-print"><?php echo esc_html($error); ?></div><?php endif; ?>

<main class="inv">
	<header class="inv-head">
		<div class="inv-brand">
			<?php if ($logo) : ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr($s['business_name']); ?>" class="inv-logo"><?php else : ?><div class="inv-word"><?php echo esc_html($s['business_name']); ?></div><?php endif; ?>
			<div class="inv-biz"><?php echo nl2br(esc_html($s['business_addr'])); ?><br><?php echo esc_html($s['business_phone']); ?> · <?php echo esc_html($s['business_email']); ?></div>
		</div>
		<div class="inv-meta">
			<div class="inv-kicker">Invoice</div>
			<div class="inv-num"><?php echo esc_html($b['number']); ?></div>
			<span class="inv-status st-<?php echo esc_attr($status); ?>"><?php echo esc_html(DJP_Bookings::status_label($status)); ?></span>
			<dl>
				<dt>Issued</dt><dd><?php echo esc_html(date_i18n('M j, Y', $b['created'])); ?></dd>
				<?php if ($status !== 'paid') : ?><dt>Due</dt><dd><?php echo esc_html(date_i18n('M j, Y', $b['due'])); ?></dd><?php endif; ?>
			</dl>
		</div>
	</header>

	<section class="inv-parties">
		<div>
			<h3>Billed to</h3>
			<p><strong><?php echo esc_html(trim($c['first'] . ' ' . $c['last'])); ?></strong><br><?php echo esc_html($c['email']); ?><br><?php echo esc_html($c['phone']); ?></p>
		</div>
		<div>
			<h3>Event</h3>
			<p><strong><?php echo esc_html($e['type'] ?: 'Event'); ?></strong><?php if (!empty($e['guests'])) echo ' · ' . esc_html($e['guests']) . ' guests'; ?><br>
			<?php if (!empty($e['date'])) echo esc_html(date_i18n('l, F j, Y', strtotime($e['date']))); ?><br>
			<?php echo esc_html(trim($fmtTime($e['start'] ?? '') . ' – ' . $fmtTime($e['end'] ?? ''), ' –')); ?><?php if (!empty($e['hours'])) echo ' (' . esc_html(DJP_Pricing::num($e['hours'])) . ' hrs)'; ?><br>
			<?php echo esc_html(implode(', ', array_filter([$e['venue'] ?? '', $e['address'] ?? '', $e['city'] ?? '']))); ?></p>
		</div>
	</section>

	<table class="inv-lines">
		<thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead>
		<tbody>
		<?php foreach ($q['lines'] as $l) : ?>
			<tr><td><strong><?php echo esc_html($l['label']); ?></strong><?php if ($l['desc']) : ?><small><?php echo esc_html($l['desc']); ?></small><?php endif; ?></td>
			<td class="r"><?php echo esc_html(DJP_Pricing::num($l['qty'])); ?></td><td class="r"><?php echo esc_html(djp_money($l['unit'])); ?></td><td class="r"><?php echo esc_html(djp_money($l['total'])); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<div class="inv-bottom">
		<div class="inv-notes">
			<?php if (!empty($e['notes'])) : ?><h3>Your notes</h3><p><?php echo nl2br(esc_html($e['notes'])); ?></p><?php endif; ?>
			<?php if (!empty($b['payments'])) : ?>
				<h3>Payments</h3>
				<ul class="inv-pays"><?php foreach ($b['payments'] as $p) : ?><li><span><?php echo esc_html(date_i18n('M j, Y', $p['t'])); ?> · <?php echo esc_html($p['method']); ?></span><strong><?php echo esc_html(djp_money($p['amount'])); ?></strong></li><?php endforeach; ?></ul>
			<?php endif; ?>
			<h3>Terms</h3><p class="inv-terms"><?php echo nl2br(esc_html($s['terms'])); ?></p>
		</div>
		<table class="inv-totals">
			<tr><td>Subtotal</td><td><?php echo esc_html(djp_money($q['subtotal'])); ?></td></tr>
			<?php foreach ($q['discounts'] as $dc) : ?><tr class="disc"><td><?php echo esc_html($dc['label']); ?></td><td>-<?php echo esc_html(djp_money($dc['amount'])); ?></td></tr><?php endforeach; ?>
			<?php if ($q['tax'] > 0) : ?><tr><td><?php echo esc_html($q['tax_label']); ?></td><td><?php echo esc_html(djp_money($q['tax'])); ?></td></tr><?php endif; ?>
			<tr class="tot"><td>Total</td><td><?php echo esc_html(djp_money($q['total'])); ?></td></tr>
			<?php if ($b['paid'] > 0) : ?><tr><td>Paid</td><td>-<?php echo esc_html(djp_money($b['paid'])); ?></td></tr><?php endif; ?>
			<tr class="due"><td>Balance due</td><td><?php echo esc_html(djp_money($b['balance'])); ?></td></tr>
		</table>
	</div>

	<?php if ($canPay) : ?>
	<section class="inv-pay no-print" id="pay">
		<div class="inv-pay-head"><h2>Pay securely by card</h2>
			<div class="cards" aria-label="Accepted cards"><span>VISA</span><span>Mastercard</span><span>AMEX</span><span>Discover</span></div></div>
		<form method="post" class="inv-pay-opts">
			<?php if ($depositAvail) : ?>
			<button name="djp_pay" value="deposit" class="pay-btn primary"><span class="pb-k">Secure my date</span><span class="pb-a">Pay <?php echo esc_html(DJP_Pricing::num($q['deposit_pct'])); ?>% deposit · <?php echo esc_html(djp_money($q['deposit'])); ?></span></button>
			<button name="djp_pay" value="full" class="pay-btn"><span class="pb-k">Pay in full</span><span class="pb-a"><?php echo esc_html(djp_money($b['balance'])); ?></span></button>
			<?php else : ?>
			<button name="djp_pay" value="full" class="pay-btn primary"><span class="pb-k"><?php echo $b['paid'] > 0 ? 'Pay remaining balance' : 'Pay invoice'; ?></span><span class="pb-a"><?php echo esc_html(djp_money($b['balance'])); ?></span></button>
			<?php endif; ?>
		</form>
		<p class="inv-secure">🔒 Payments are processed on our secure checkout. We never see or store your card number.</p>
	</section>
	<?php elseif ($status === 'paid') : ?>
	<section class="inv-paid-stamp"><span>PAID</span><p><?php echo esc_html($s['thanks']); ?></p></section>
	<?php endif; ?>

	<footer class="inv-foot">Questions about this invoice? Call <?php echo esc_html($s['business_phone']); ?> or email <a href="mailto:<?php echo esc_attr($s['business_email']); ?>"><?php echo esc_html($s['business_email']); ?></a>.</footer>
</main>
</body>
</html>

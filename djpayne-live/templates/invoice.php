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
$br = DJP_Issuers::brand($b);
$bank = ['accounts' => $br['accounts'], 'note' => $br['note']];
$s = array_merge($s, ['business_name' => $br['name'], 'business_addr' => $br['addr'], 'business_phone' => $br['phone'], 'business_email' => $br['email'], 'terms' => $br['terms'], 'thanks' => $br['thanks']]);
$logo = $br['own'] ? $logo : $br['logo'];
$hasEvent = !empty($e['type']) || !empty($e['date']) || !empty($e['venue']) || !empty($e['start']);
$rcpts = class_exists('DJP_Bank') ? DJP_Bank::receipts($b) : [];
$cardOn = $br['card'] && class_exists('DJP_Woo') && DJP_Woo::has_gateway();
$rcptSt = ['new' => ['Checking', 'r-new'], 'approved' => ['Accepted', 'r-ok'], 'rejected' => ['Not accepted', 'r-bad']];
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html('Invoice ' . $b['number'] . (!empty($b['event']['name']) ? ' · ' . $b['event']['name'] : '') . ' · ' . DJP_Issuers::brand($b)['name']); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anton&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url(DJP_URL . 'assets/invoice.css?v=' . DJP_VERSION); ?>">
</head>
<body class="djp-inv-body">
<div class="inv-top no-print">
	<?php if ($br['own']) : ?><a class="inv-back" href="<?php echo esc_url(home_url('/')); ?>">← <?php echo esc_html($s['business_name']); ?></a><?php elseif ($br['website']) : ?><a class="inv-back" href="<?php echo esc_url($br['website']); ?>" rel="noopener">← <?php echo esc_html($s['business_name']); ?></a><?php else : ?><span class="inv-back"><?php echo esc_html($s['business_name']); ?></span><?php endif; ?>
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
<?php if (!empty($_GET['receipt']) && !$error) : ?>
	<div class="inv-banner ok no-print"><strong>Receipt received — thank you!</strong> We'll check it against our account and confirm by email, usually within one business day.</div>
<?php endif; ?>
<?php if ($error) : ?><div class="inv-banner err no-print"><?php echo esc_html($error); ?></div><?php endif; ?>

<main class="inv">
	<header class="inv-head">
		<div class="inv-brand">
			<?php if ($logo) : ?><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr($s['business_name']); ?>" class="inv-logo"><?php else : ?><div class="inv-word"><?php echo esc_html($s['business_name']); ?></div><?php endif; ?>
			<div class="inv-biz"><?php echo implode('<br>', array_filter([nl2br(esc_html($s['business_addr'])), esc_html(implode(' · ', array_filter([$s['business_phone'], $s['business_email']]))), $br['own'] ? '' : esc_html(preg_replace('#^https?://#', '', untrailingslashit($br['website'])))])); ?></div>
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

	<?php if (!empty($e['name'])) : ?><h1 class="inv-title"><?php echo esc_html($e['name']); ?></h1><?php endif; ?>
	<section class="inv-parties">
		<div>
			<h3>Billed to</h3>
			<p><strong><?php echo esc_html(trim($c['first'] . ' ' . $c['last'])); ?></strong><br><?php echo esc_html($c['email']); ?><br><?php echo esc_html($c['phone']); ?></p>
		</div>
		<?php if ($hasEvent) : ?><div>
			<h3>Event</h3>
			<p><strong><?php echo esc_html($e['type'] ?: 'Event'); ?></strong><?php if (!empty($e['guests'])) echo ' · ' . esc_html($e['guests']) . ' guests'; ?><br>
			<?php
			$djp_ed = DJP_Bookings::end_date($e);
			if (!empty($e['date'])) echo esc_html(date_i18n('l, F j, Y', strtotime($e['date']))) . (!empty($e['start']) ? ' · ' . esc_html($fmtTime($e['start'])) : '') . '<br>';
			if (!empty($e['end']) || ($djp_ed && $djp_ed !== ($e['date'] ?? ''))) echo 'Ends ' . esc_html(trim(($djp_ed && $djp_ed !== ($e['date'] ?? '') ? date_i18n('l, F j, Y', strtotime($djp_ed)) . ' · ' : '') . $fmtTime($e['end'] ?? ''), ' ·'));
			?><?php if (!empty($e['hours'])) echo ' (' . esc_html(DJP_Pricing::num($e['hours'])) . ' hrs)'; ?><br>
			<?php echo esc_html(implode(', ', array_filter([$e['venue'] ?? '', $e['address'] ?? '', $e['city'] ?? '']))); ?></p>
		</div><?php endif; ?>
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
			<?php if (!empty($e['notes'])) : ?><h3><?php echo $br['own'] ? 'Your notes' : 'Notes'; ?></h3><p><?php echo nl2br(esc_html($e['notes'])); ?></p><?php endif; ?>
			<?php if (!empty($b['payments'])) : ?>
				<h3>Payments</h3>
				<ul class="inv-pays"><?php foreach ($b['payments'] as $p) : ?><li><span><?php echo esc_html(date_i18n('M j, Y', $p['t'])); ?> · <?php echo esc_html($p['method']); ?></span><strong><?php echo esc_html(djp_money($p['amount'])); ?></strong></li><?php endforeach; ?></ul>
			<?php endif; ?>
			<?php if (trim($s['terms']) !== '') : ?><h3>Terms</h3><p class="inv-terms"><?php echo nl2br(esc_html($s['terms'])); ?></p><?php endif; ?>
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

	<?php if ($canPay && $bank['accounts']) : ?>
	<section class="inv-bank" id="bank">
		<div class="inv-bank-head"><h2>Pay by bank transfer</h2><span class="inv-bank-due">Balance due <b><?php echo esc_html(djp_money($b['balance'])); ?></b><?php if ($depositAvail) : ?> · deposit <b><?php echo esc_html(djp_money($q['deposit'])); ?></b><?php endif; ?></span></div>
		<div class="inv-accts">
		<?php foreach ($bank['accounts'] as $a) : ?>
			<div class="inv-acct">
				<div class="inv-acct-bank"><?php echo esc_html($a['bank']); ?><?php if ($a['branch']) : ?><small><?php echo esc_html($a['branch']); ?></small><?php endif; ?></div>
				<dl>
					<?php foreach (['holder' => 'Account name', 'number' => 'Account #', 'transit' => 'Branch #', 'type' => 'Account type', 'swift' => 'SWIFT / BIC'] as $k => $lab) : if (($a[$k] ?? '') === '') continue; ?>
					<dt><?php echo esc_html($lab); ?></dt><dd><span><?php echo esc_html($a[$k]); ?></span><?php if (in_array($k, ['number', 'transit', 'swift'], true)) : ?><button type="button" class="inv-copy no-print" data-copy="<?php echo esc_attr($a[$k]); ?>" aria-label="Copy <?php echo esc_attr($lab); ?>">Copy</button><?php endif; ?></dd>
					<?php endforeach; ?>
				</dl>
			</div>
		<?php endforeach; ?>
		</div>
		<?php if (!empty($br['warn'])) : ?><p class="inv-bank-warn"><?php echo esc_html($br['warn']); ?></p><?php endif; ?>
		<?php if ($bank['note']) : ?><p class="inv-bank-note"><?php echo esc_html(str_replace('{number}', $b['number'], $bank['note'])); ?></p><?php endif; ?>

		<?php if ($rcpts) : ?>
		<div class="inv-rcpts">
			<h3>Your receipts</h3>
			<ul><?php foreach (array_reverse($rcpts) as $rc) : $st = $rcptSt[$rc['status']] ?? $rcptSt['new']; ?>
				<li><span class="r-file"><?php echo $rc['mime'] === 'application/pdf' ? '📄' : '🖼️'; ?> <?php echo esc_html($rc['name']); ?><small><?php echo esc_html(date_i18n('M j, Y g:i A', $rc['t'])); ?><?php if ($rc['amount'] > 0) echo ' · ' . esc_html(djp_money($rc['amount'])); ?></small><?php if ($rc['status'] === 'rejected' && !empty($rc['reason'])) : ?><small class="r-why"><?php echo esc_html($rc['reason']); ?></small><?php endif; ?></span><span class="r-st <?php echo esc_attr($st[1]); ?>"><?php echo esc_html($st[0]); ?></span></li>
			<?php endforeach; ?></ul>
		</div>
		<?php endif; ?>

		<form method="post" enctype="multipart/form-data" class="inv-up no-print" id="upload">
			<h3>Already paid? Upload your receipt</h3>
			<p class="inv-up-hint">A photo or screenshot of your transfer confirmation, or a PDF from your bank. JPG, PNG or PDF, up to <?php echo (int) DJP_Bank::MAX_MB; ?> MB.</p>
			<?php wp_nonce_field('djp_rcpt_' . $b['key'], '_djpn'); ?>
			<input type="hidden" name="djp_receipt" value="1">
			<label class="inv-drop"><input type="file" name="receipt" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf,.jpg,.jpeg,.png,.pdf,.heic" required><span class="inv-drop-t"><b>📎 Choose receipt</b><small data-fname>Tap to take a photo or pick a file</small></span></label>
			<div class="inv-up-f">
				<label>Amount you sent<input name="amount" inputmode="decimal" value="<?php echo esc_attr(number_format($b['balance'], 2, '.', '')); ?>"></label>
				<label>Paid into<select name="bank"><?php foreach ($bank['accounts'] as $i => $a) : ?><option value="<?php echo (int) $i; ?>"><?php echo esc_html(DJP_Bank::label($a)); ?></option><?php endforeach; ?><option value="">Not sure</option></select></label>
				<label class="w2">Note <small>(optional — transfer reference, the name it came from…)</small><input name="note" maxlength="200"></label>
			</div>
			<button class="inv-up-btn" type="submit"><span class="pb-a">📤 Upload receipt</span></button>
			<p class="inv-up-ok">We'll check it against our account and confirm by email.</p>
		</form>
	</section>
	<?php endif; ?>

	<?php if ($canPay && $cardOn) : ?>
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
	<?php endif; ?>
	<?php if ($status === 'paid') : ?>
	<section class="inv-paid-stamp"><span>PAID</span><p><?php echo esc_html($s['thanks']); ?></p></section>
	<?php endif; ?>

	<?php if ($s['business_phone'] || $s['business_email']) : ?><footer class="inv-foot">Questions about this invoice? <?php if ($s['business_phone']) : ?>Call <?php echo esc_html($s['business_phone']); ?><?php endif; ?><?php if ($s['business_phone'] && $s['business_email']) echo ' or '; ?><?php if ($s['business_email']) : ?>email <a href="mailto:<?php echo esc_attr($s['business_email']); ?>"><?php echo esc_html($s['business_email']); ?></a><?php endif; ?>.</footer><?php endif; ?>
</main>
<script>
(function(){
document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){var t=b.getAttribute('data-copy');var done=function(){b.textContent='Copied';b.classList.add('ok');setTimeout(function(){b.textContent='Copy';b.classList.remove('ok');},1600);};if(navigator.clipboard)navigator.clipboard.writeText(t).then(done,function(){prompt('Copy:',t);});else prompt('Copy:',t);});});
var f=document.querySelector('.inv-up input[type=file]');if(f)f.addEventListener('change',function(){var n=document.querySelector('[data-fname]'),x=f.files&&f.files[0];if(!x)return;if(x.size><?php echo (int) DJP_Bank::MAX_MB; ?>*1048576){alert('That file is too big — the limit is <?php echo (int) DJP_Bank::MAX_MB; ?> MB.');f.value='';return;}n.textContent=x.name+' · '+(x.size/1048576).toFixed(1)+' MB';f.closest('.inv-drop').classList.add('has');});
var u=document.querySelector('.inv-up');if(u)u.addEventListener('submit',function(){var b=u.querySelector('.inv-up-btn');b.disabled=true;b.querySelector('.pb-a').textContent='Uploading…';});
})();
</script>
</body>
</html>

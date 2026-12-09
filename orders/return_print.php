<? include "../config/core.php";
	// Қайтару чегі: order_print.php-мен бірдей стиль мен ені (config/receipt.php баптауы), тақырып «ҚАЙТАРУ / ВОЗВРАТ»
	if (!$user_id) exit();
	require_once "../config/retail_return.php"; require_once "../config/receipt.php";
	$r = rtn::ok() ? rtn::get((int)@$_GET['id'], (int)$company) : null;
	if (!$r) exit();
	$items = rtn::items($r['id']);
	$branch_d = fun::branch($r['branch_id']);
	$rc = receipt::get($company, (int)$r['branch_id']);
	$on = function ($k) use ($rc) { return !empty($rc[$k]); };
	$pw = (int)(@$_GET['w'] ?: (@$_COOKIE['pw'] ?: ($rc['width'] ?: @$branch_d['print_width']))); // cookie pw: осы кассаның принтері (Принтерлер беті)
	if ($pw != 58) $pw = 80;
	$ptitle = trim((string)$rc['rtitle']) ?: (trim((string)@$branch_d['print_title']) ?: 'Berik Duken');
	$ms = ['cash' => 'Наличные', 'qr' => 'Kaspi QR', 'transfer' => 'Перевод'];
	$u = $r['user_id'] ? fun::user($r['user_id']) : null;
	$e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	// Кэшбэк қозғалыстары осы құжат бойынша (loyalty::on_return, ледгерде note = 'ret#id')
	$cbk = ['back' => 0, 'earn' => 0];
	try { foreach (stk::all("select type, amount from company_client_cashback where order_id = ? and (note = ? or note like ?)", [(int)$r['order_id'], 'ret#'.(int)$r['id'], 'ret#'.(int)$r['id'].' %']) as $x) $cbk[$x['type'] == 'ret_back' ? 'back' : 'earn'] += abs((int)$x['amount']); } catch (Throwable $ex) {}
?>
<link rel="icon" href="/assets/img/logo/favicon-32.png?v=2" />
<link rel="stylesheet" href="/assets/css/print.css?v=<?=@filemtime('../assets/css/print.css')?>" />
<div class="app p<?=$pw?> fs_<?=$rc['font']?> ts_<?=$rc['title_size']?>">
	<div class="head">
		<? if ($on('title_on')): ?><div class="branch_name"><?=$e($ptitle)?></div><? endif ?>
		<div class="pred_order"><div>ҚАЙТАРУ / ВОЗВРАТ</div></div>
	</div>
	<div class="head2">
		<div class="number"><?=$e(@$branch_d['code'])?>R<?=(int)$r['number']?></div>
		<div class="head_bd"><div class=""><b><?=date('d-m-Y, H:i', strtotime($r['ins_dt']))?></b></div></div>
		<div class="additional">Чек № <?=$e(@$branch_d['code'])?><?=(int)$r['onum']?><?=($u ? ' · '.$e(@$u['name']) : '')?></div>
	</div>
	<table>
		<tr class="tr_border"><td><b><?=$e($rc['l_name'])?></b></td><td width="40" align="center"><b><?=$e($rc['l_qty'])?></b></td><td width="50" align="right"><b><?=$e($rc['l_sum'])?></b></td></tr>
		<? foreach ($items as $i): ?>
		<tr class="tr" valign="top"><td align="left"><?=$e(trim((string)($i['name_ru'] ?: $i['name_kz'])))?></td><td class="san" align="center"><?=($i['kg'] !== null ? $e(rtrim(rtrim(number_format((float)$i['kg'], 3, ',', ''), '0'), ',').' '.un::lbl(un::frac(@$i['punit']) ? $i['punit'] : 'kg')) : (int)round((float)$i['qty']))?></td><td align="right">-<?=(int)$i['sum']?></td></tr>
		<? endforeach ?>
		<tr class="tr_sep2"><td colspan="3"></td></tr><tr class="tr_sep1"><td colspan="3"></td></tr><tr class="tr_sep2"><td colspan="3"></td></tr>
		<tr class="tr"><td align="left"><b>ИТОГО ВОЗВРАТ</b></td><td></td><td align="right"><b>-<?=(int)$r['total']?></b></td></tr>
		<? if ((int)$r['debt_off'] > 0): ?><tr class="tr"><td align="left">Списано с долга</td><td></td><td align="right">-<?=(int)$r['debt_off']?></td></tr><? endif ?>
		<tr class="tr"><td align="left"><b>К выдаче: <?=$e($ms[$r['method']] ?? $r['method'])?></b></td><td></td><td align="right"><b><?=(int)$r['refund_sum']?></b></td></tr>
		<? if ($cbk['back'] > 0): ?><tr class="tr"><td align="left">Кэшбэк возвращён на баланс</td><td></td><td align="right">+<?=$cbk['back']?></td></tr><? endif ?>
		<? if ($cbk['earn'] > 0): ?><tr class="tr"><td align="left">Кэшбэк за покупку списан</td><td></td><td align="right">-<?=$cbk['earn']?></td></tr><? endif ?>
	</table>
	<? if (trim((string)$r['reason']) !== ''): ?><div class="additional">Причина: <?=$e($r['reason'])?></div><? endif ?>
	<? if ($on('show_client') && trim((string)$r['phone']) !== ''): ?><div class="clens"><div class="clens2"><p><?=$e($rc['l_ph'])?>: <b>8<?=$e($r['phone'])?></b></p></div></div><? endif ?>
	<? if (trim($rc['footer']) !== ''): ?><div class="rc_foot"><?=nl2br($e($rc['footer']))?></div><? endif ?>
</div>
<script>
	<? if ($pw == 58): ?>document.body.className += ' b58';<? endif ?>
	window.onload = function() { window.print(); }
</script>

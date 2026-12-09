<? include "../config/core.php";
	// Қайтарулар: қайтару құжаттарының тізімі (күн бойынша, orders/index.php-дағыдай 06:00 шекарасы)
	if (!$user_id) { header('location: /'); exit(); }
	require_once "../config/retail_return.php";
	$menu_name = 'orders';
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$m = function ($v) { return number_format((float)$v, 0, '', ' ').' ₸'; };
	$own_br = (int)@$user_right['branch_id'];
	$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)@$_GET['time']) ? $_GET['time'] : '';
	$from = $day ? date('Y-m-d 06:00:00', strtotime($day)) : $start_cdate;
	$to = $day ? date('Y-m-d 06:00:00', strtotime("$from +1 day")) : $end_cdate;
	$rows = rtn::ok() ? stk::all("select r.*, o.number onum, o.branch_id obr, u.name uname from retail_return r left join retail_orders o on o.id = r.order_id left join user u on u.id = r.user_id
		where r.company_id = ? and r.ins_dt >= ? and r.ins_dt < ?".($own_br ? " and r.branch_id = ".$own_br : '')." order by r.id desc limit 500", [(int)$company, $from, $to]) : [];
	$ms = ['bank' => paytp::name('bank'), 'qr' => 'Kaspi QR', 'transfer' => paytp::name('transfer'), 'cash' => paytp::name('cash')];
	$sum = 0; foreach ($rows as $r) $sum += (int)$r['total'];
?>
<? include "../block/header.php"; ?>
	<style>
		.rl_c { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; margin-bottom: 8px; padding: 12px 16px; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 12px }
		.rl_n { font-weight: 700 } .rl_s { font-weight: 700; text-align: right; font-variant-numeric: tabular-nums } .rl_d { font-size: 13px; color: #6b716d } .rl_d2 { font-size: 13px; color: #6b716d; text-align: right }
		.rl_w { max-width: 900px } .rl_e { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 22px; color: #6b716d }
	</style>
	<div class="bl_c"><div class="head_c or_head"><h1><?=t::w('Returns', 'Қайтарулар')?></h1></div></div>
	<div class="bl_c rl_w">
		<div class="uc_uin_other" style="margin-bottom:12px; display:flex; gap:10px; flex-wrap:wrap; align-items:center">
			<a class="pre_tab" href="/orders/"><i class="fal fa-arrow-left"></i> <?=t::w('Sales list', 'Сатылымдар')?></a>
			<form method="get" class="form_im" style="margin:0"><input class="form_dt" type="date" name="time" value="<?=$h(date('Y-m-d', strtotime($from)))?>" onchange="this.form.submit()"></form>
			<b><?=t::w('Total', 'Жиыны')?>: <?=$m($sum)?></b>
		</div>
		<? if (!$rows): ?><div class="rl_e"><?=t::w('No returns for this day', 'Бұл күні қайтару жоқ')?></div><? endif ?>
		<? foreach ($rows as $r): $br = fun::branch($r['branch_id']); ?>
			<a class="rl_c" href="/orders/return_print.php?id=<?=(int)$r['id']?>" target="_blank" rel="noopener" style="color:inherit;text-decoration:none">
				<span class="rl_n"><?=t::w('Return', 'Қайтару')?> №<?=$h(@$br['code'])?><?=(int)$r['number']?> · <?=t::w('order', 'тапсырыс')?> #<?=(int)$r['onum']?></span><span class="rl_s">−<?=$m($r['total'])?></span>
				<span class="rl_d"><?=$h(date('d.m.Y H:i', strtotime($r['ins_dt'])))?> · <?=$h($r['uname'])?><?=($r['reason'] !== '' ? ' · '.$h($r['reason']) : '')?></span>
				<span class="rl_d2"><?=$h($ms[$r['method']] ?? $r['method'])?> <?=$m($r['refund_sum'])?><?=((int)$r['debt_off'] > 0 ? ' · '.t::w('debt', 'қарыз').' −'.$m($r['debt_off']) : '')?></span>
			</a>
		<? endforeach ?>
	</div>
<? include "../block/footer.php"; ?>

<? include "../config/core.php";

	// Сату тізімі (кассадағы «Тапсырыстар»): админдегі тізіммен бірдей — кесте жолдары + оң жақ ақпарат панелі (orders/sl_lib.php)
	if (!$user_id) header('location: /');

	$cmp = fun::company($company);
	if ($cmp['ins_dt'] != null && $cmp['end_dt'] != null) {
		$result = intval((strtotime($cmp['end_dt']) - strtotime(date("d.m.Y"))) / (60*60*24));
		if ($result <= 0) header('location: /exit.php');
	}

	// Точкаға бекітілген оператор (company_staff.branch_id) тек өз точкасының тапсырыстарын көреді. Точкасы жоқ оператор барлық точканы көреді.
	$own_branch = (int)@$user_right['branch_id'];
	$branch_lock = $own_branch > 0;
	$br_names = [];
	$brq = db::query("select id, name from company_branch where company_id = '$company' order by number asc, id asc");
	while ($brq && $brr = mysqli_fetch_assoc($brq)) $br_names[(int)$brr['id']] = $brr['name'];
	$sel_br = $branch_lock ? $own_branch : (int)@$_GET['branch'];
	if ($sel_br && !isset($br_names[$sel_br])) $sel_br = 0;

	require_once __DIR__.'/sl_lib.php';
	// әдепкі: бүгінгі жұмыс күні (sl::where d1/d2 жоқ болса бүгінді алады)
	[$f, $where] = sl::where($_GET, ['company' => (int)$company, 'paid_only' => true, 'branch' => $sel_br]);
	$d_all = sl::load($where);
	$cashiers = sl::cashiers($company);
	$rt_on = false; require_once __DIR__.'/../config/retail_return.php'; $rt_on = rtn::ok();

	// site setting
	$menu_name = 'orders';
	$pod_menu_name = 'main';
	$css = ['orders', 'saleslist'];
	$js = ['orders', 'saleslist'];
?>
<? include "../block/header.php"; ?>

	<div class="">

		<div class="bl_c">
			<div class="head_c or_head">
				<h1><?=t::w('Orders', 'Тапсырыстар')?></h1>
			</div>
		</div>

		<div class="bl_c">
			<? if ($rt_on || (!$branch_lock && count($br_names) > 1)): ?>
			<div class="sl_tabs">
				<? if ($rt_on): ?><a class="pre_tab" href="/orders/returns.php"><i class="fal fa-undo"></i> Қайтарулар</a><? endif ?>
				<? if (!$branch_lock && count($br_names) > 1): $bq = $_GET; unset($bq['branch']); ?>
					<a class="pre_tab <?=(!$sel_br ? 'pre_tab_act' : '')?>" href="/orders/<?=($bq ? '?'.htmlspecialchars(http_build_query($bq)) : '')?>"><i class="fal fa-store"></i> Барлығы</a>
					<? foreach ($br_names as $bid => $bnm): $bq2 = $bq; $bq2['branch'] = $bid; ?>
					<a class="pre_tab <?=($sel_br == $bid ? 'pre_tab_act' : '')?>" href="/orders/?<?=htmlspecialchars(http_build_query($bq2))?>"><?=htmlspecialchars($bnm)?></a>
					<? endforeach ?>
				<? endif ?>
			</div>
			<? endif ?>
			<?=sl::form($f, $cashiers, ['branch' => (!$branch_lock ? $sel_br : 0)])?>
		</div>

		<div class="bl_c">
			<div class="uc_u sl_list">
				<? if ($d_all['rows']): echo sl::table($d_all, $cashiers); else: ?>
					<div class="ds_nr"><i class="fal fa-inbox"></i><p><?=($f['d1'] === $f['d2'] ? 'Бұл күні сатылым жоқ' : 'Бұл кезеңде сатылым жоқ')?></p></div>
				<? endif ?>
			</div>
		</div>

	</div>

	<style>
		.sl_tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; }
		.uc_u.sl_list { display: block; background: transparent; box-shadow: none; }
		@media (min-width: 900px) { .sl_f { flex-direction: row; flex-wrap: wrap; align-items: flex-end; } .sl_f .sl_row { flex: 1 1 300px; } .sl_f .sl_row:last-child { flex: 0 1 240px; } }
	</style>

<? include "../block/footer.php"; ?>

	<?=sl::shell()?>
	<? include_once "../shift/lib.php"; include "../shift/ov.php"; // смена ашық емес болса төлем қабылдағанда «Сменаны ашу» терезесі ?>

<? include "../config/core.php";

	// Принтерлер (2026-12-09): чек принтері (термо, 58/80 мм) мен жапсырма принтерінің (этикетка) баптауы, тест басу.
	// Профиль мәзірінен ашылады. Бұл файл pos.duken.c/printers мен adm.duken.c/printers ішінде БІРДЕЙ.
	// Браузер принтерді өзі таңдай алмайды (оны басу терезесі сұрайды), сондықтан мұнда қағаз өлшемі ғана сақталады:
	//  - чек ені осы құрылғыға: cookie pw (58 / 80, жоқ = компания баптауы) — кассада orders/order_print.php, return_print.php, shift/report.php оқиды;
	//  - жапсырма өлшемі: cookie lb_set (config/label.php), «Жапсырма басу» беті осыдан бастайды.
	if (!$user_id || !$company) { header('location: /'); exit(); }
	require_once "../config/receipt.php"; require_once "../config/barcode.php"; require_once "../config/label.php";
	$cmp = (int)$company;
	$is_adm = is_file(__DIR__.'/../products/labels.php'); // админ: чек ені компания баптауында (/receipt/), құрылғыға бөлек емес
	$lb_url = $is_adm ? '/products/labels.php' : '/labels/';
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };

	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (isset($_POST['pw']) && !$is_adm) {
			$v = (int)$_POST['pw'];
			setcookie('pw', in_array($v, [58, 80], true) ? (string)$v : '', ['expires' => in_array($v, [58, 80], true) ? time() + 31536000 : 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
		}
		if (isset($_POST['t'])) lbl::opts(['t' => (string)$_POST['t']], true);
		header('location: /printers/?ok'); exit();
	}

	// Компания баптауындағы чек ені (Чек беті, болмаса точка), осы құрылғының таңдауы
	$bid = (int)@$branch;
	$rc = receipt::get($cmp, $bid);
	$bw = $bid ? (int)@mysqli_fetch_row(db::query("select print_width from company_branch where id = '$bid' and company_id = '$cmp'"))[0] : 0;
	$auto = (int)($rc['width'] ?: $bw) == 58 ? 58 : 80;
	$dev = $is_adm ? 0 : (int)@$_COOKIE['pw']; if ($dev != 58 && $dev != 80) $dev = 0;
	$pw = $dev ?: $auto;
	$lo = lbl::opts([], true); $lt = $lo['t'];

	$menu_name = 'printers';
	$page_name = 'Принтерлер'; $page_key = 'Printers';
	$css = []; $js = [];
?>
<? include "../block/header.php"; ?>
	<style>
		.pr_w { max-width: 760px }
		.pr_box { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 18px; margin-bottom: 12px }
		.pr_box h2 { display: flex; align-items: center; gap: 10px; margin: 0 0 4px; font-size: 18px; font-weight: 700 }
		.pr_box h2 i { color: #0c8f59 }
		.pr_d { color: #6b716d; font-size: 14px; margin: 0 0 14px }
		.pr_l { font-size: 13px; color: #6b716d; margin: 0 0 6px }
		.pr_seg { display: inline-flex; flex-wrap: wrap; border: 1px solid #e6e8e4; border-radius: 10px; overflow: hidden; margin-bottom: 14px }
		.pr_seg button { min-height: 44px; padding: 0 16px; border: 0; background: #fff; color: #545a56; font: inherit; font-weight: 600; cursor: pointer }
		.pr_seg button + button { border-left: 1px solid #e6e8e4 }
		.pr_seg button.on { background: #e7f5ee; color: #08794b }
		.pr_row { display: flex; flex-wrap: wrap; gap: 8px }
		.pr_btn { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 16px; border: 1px solid #d6dbd8; border-radius: 10px; background: #fff; color: #1c1f1d; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none }
		.pr_btn:hover { border-color: #0c8f59; color: #0c8f59 }
		.pr_btn.pr_g { background: #0c8f59; border-color: #0c8f59; color: #fff } .pr_btn.pr_g:hover { background: #0a7c4d; color: #fff }
		.pr_how { margin: 0; padding-left: 20px; color: #3c413e; font-size: 14px; line-height: 1.55 }
		.pr_how li { list-style: decimal }
		.pr_how li + li { margin-top: 4px }
		.pr_ok { color: #08794b; font-size: 14px; font-weight: 600; margin: 0 0 12px }
	</style>
	<? if (!$is_adm): ?><div class="bl_c"><div class="head_c or_head"><h1><?=t::w('Printers', 'Принтерлер')?></h1></div></div><? endif ?>
	<div class="bl_c pr_w">
		<? if (isset($_GET['ok'])): ?><p class="pr_ok" role="status"><i class="far fa-check"></i> <?=t::w('Saved', 'Сақталды')?></p><? endif ?>

		<section class="pr_box">
			<h2><i class="fal fa-receipt"></i> <?=t::w('pr:Receipt printer', 'Чек принтері')?></h2>
			<p class="pr_d"><?=t::w('pr:receipt_d', 'Термопринтер: сатылым чегі, қайтару чегі, X және Z есеп.')?></p>
			<? if ($is_adm): ?>
				<p class="pr_d"><?=t::w('pr:Paper width', 'Қағаз ені')?>: <b><?=$auto?> <?=t::w('mm', 'мм')?></b>. <?=t::w('pr:adm_w', 'Барлық кассаға ортақ баптау «Чек» бетінде. Бір кассаның принтері басқа болса, сол кассаның «Принтерлер» бетінде өзгертіледі.')?></p>
				<div class="pr_row">
					<a class="pr_btn pr_g" href="/printers/test.php?w=<?=$auto?>" target="_blank" rel="noopener"><i class="fal fa-print"></i> <?=t::w('pr:Test receipt', 'Тест чек')?></a>
					<a class="pr_btn" href="/receipt/"><i class="fal fa-sliders-h"></i> <?=t::w('pr:Receipt settings', 'Чек баптауы')?></a>
				</div>
			<? else: ?>
				<form method="post" action="/printers/">
					<p class="pr_l"><?=t::w('pr:dev_w', 'Осы кассадағы қағаз ені')?></p>
					<div class="pr_seg" role="group" aria-label="<?=$h(t::w('pr:Paper width', 'Қағаз ені'))?>">
						<button type="submit" name="pw" value="0" class="<?=(!$dev ? 'on' : '')?>"><?=t::w('pr:Auto', 'Авто')?> (<?=$auto?> <?=t::w('mm', 'мм')?>)</button>
						<button type="submit" name="pw" value="80" class="<?=($dev == 80 ? 'on' : '')?>">80 <?=t::w('mm', 'мм')?></button>
						<button type="submit" name="pw" value="58" class="<?=($dev == 58 ? 'on' : '')?>">58 <?=t::w('mm', 'мм')?></button>
					</div>
				</form>
				<div class="pr_row">
					<a class="pr_btn pr_g" href="/printers/test.php?w=<?=$pw?>" target="_blank" rel="noopener"><i class="fal fa-print"></i> <?=t::w('pr:Test receipt', 'Тест чек')?></a>
				</div>
			<? endif ?>
		</section>

		<section class="pr_box">
			<h2><i class="fal fa-barcode-alt"></i> <?=t::w('pr:Label printer', 'Жапсырма принтері')?></h2>
			<p class="pr_d"><?=t::w('pr:label_d', 'Штрихкод пен баға жапсырмасын (этикетка) басатын термопринтер.')?></p>
			<form method="post" action="/printers/">
				<p class="pr_l"><?=t::w('Label size', 'Жапсырма өлшемі')?>, <?=t::w('mm', 'мм')?></p>
				<div class="pr_seg" role="group" aria-label="<?=$h(t::w('Label size', 'Жапсырма өлшемі'))?>">
					<? foreach (lbl::SIZES as $k => $s): ?><button type="submit" name="t" value="<?=$k?>" class="<?=($lt === $k ? 'on' : '')?>"><?=$s[0]?>×<?=$s[1]?></button><? endforeach ?>
				</div>
			</form>
			<div class="pr_row">
				<a class="pr_btn pr_g" href="<?=$lb_url?>?test=1<?=($lt === 'a4' ? '&amp;t=58x40' : '')?>" target="_blank" rel="noopener"><i class="fal fa-print"></i> <?=t::w('pr:Test label', 'Тест жапсырма')?></a>
				<a class="pr_btn" href="<?=$lb_url?>"><i class="fal fa-tags"></i> <?=t::w('Print labels', 'Жапсырма басу')?></a>
			</div>
		</section>

		<section class="pr_box">
			<h2><i class="fal fa-question-circle"></i> <?=t::w('pr:How', 'Принтер қалай таңдалады')?></h2>
			<ol class="pr_how">
				<li><?=t::w('pr:how1', 'Браузер принтерді өзі таңдай алмайды: «Тест чек» не «Тест жапсырма» басқанда ашылатын басу терезесінде «Принтер» өрісінен керегін таңдаңыз. Браузер соңғы таңдауды есте сақтайды.')?></li>
				<li><?=t::w('pr:how2', 'Сол терезеде «Қағаз өлшемі» принтердегі қағазға сай болсын (чек: 58 не 80 мм, жапсырма: мысалы 58×40), «Жиектер: жоқ», «Масштаб: 100%».')?></li>
				<li><?=t::w('pr:how3', 'Чек пен жапсырма екі бөлек принтерде болса, браузерде әр жолы принтерді ауыстыру керек. Windows касса программасында екі принтер бөлек сақталады да, сұрамай басады.')?></li>
			</ol>
		</section>
	</div>
<? include "../block/footer.php"; ?>

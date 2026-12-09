<? include "../config/core.php";

	// Оптом / Розница: 2+ точкасы бар кассир PIN-нен кейін осында точканы таңдайды (config/ppoint.php).
	// Баға түрі точкаға бекітулі, кассир оны өзгертпейді. Бір точкасы бар кассир бұл бетке келмейді.
	if (!$user_id) { header('location: /'); exit; }
	if (!ppt::$on || count(ppt::$allowed) < 2) { header('location: /cashbox/'); exit; }

	if (isset($_GET['b'])) {
		$b = (int)$_GET['b'];
		if (in_array($b, ppt::$allowed, true)) { ppt::set($b); header('location: /cashbox/'); exit; }
	}

	$menu_name = 'cashbox';
	$css = [];
	$js = [];
?>
<? include "../block/header.php"; ?>

	<style>
		.pt_c{ min-height: calc(100vh - 120px); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 28px; padding: 24px; }
		.pt_t{ font-size: 24px; font-weight: 700; color: var(--bp-text, #1c1f1d); text-align: center; }
		.pt_l{ display: flex; flex-wrap: wrap; justify-content: center; gap: 20px; }
		.pt_i{ width: 260px; min-height: 170px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; padding: 24px; border-radius: 18px; border: 2px solid var(--bp-line, #e6e8e4); background: var(--bp-card, #fff); color: var(--bp-text, #1c1f1d); text-decoration: none; touch-action: manipulation; -webkit-tap-highlight-color: transparent; transition: border-color .15s, background .15s; }
		.pt_i:hover, .pt_i:focus-visible{ border-color: var(--bp-green, #0EA768); background: var(--bp-green-bg, #e3f5ec); outline: none; }
		.pt_i i{ font-size: 34px; color: var(--bp-green, #0EA768); }
		.pt_n{ font-size: 26px; font-weight: 700; }
		.pt_s{ font-size: 15px; color: var(--bp-muted, #767c78); }
		.pt_act{ border-color: var(--bp-green, #0EA768); }
	</style>

	<div class="pt_c">
		<div class="pt_t"><?=t::w('Choose point', 'Точканы таңдаңыз')?></div>
		<div class="pt_l">
			<? foreach (ppt::$allowed as $bid): $b = ppt::$list[$bid]; ?>
				<a class="pt_i<?=($bid == ppt::$br ? ' pt_act' : '')?>" href="/point/?b=<?=$bid?>">
					<i class="fal <?=($b['type'] == 1 ? 'fa-boxes' : 'fa-shopping-basket')?>"></i>
					<span class="pt_n"><?=htmlspecialchars($b['name'])?></span>
					<span class="pt_s"><?=ppt::type_name($b['type'])?> <?=t::w('price', 'баға')?></span>
				</a>
			<? endforeach ?>
		</div>
	</div>

<? include "../block/footer.php"; ?>

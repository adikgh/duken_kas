<? include "../config/core.php";
	require_once "../config/loyalty.php";
	require_once "../config/stop_list.php";
	$stp = stopl::ids($company); // стоп-лист: тағам қосылмайды

	// 
	if (!$user_id) header('location: /');


    $cmp = fun::company($company);
	$open = true; $result = 0;
	if ($cmp['ins_dt'] != null && $cmp['end_dt'] != null) {
		$result = intval((strtotime($cmp['end_dt']) - strtotime(date("d.m.Y"))) / (60*60*24));
		if ($result <= 0) header('location: /exit.php');
	}


	// Бірнеше касса қатары (Касса-1, Касса-2 ...): компанияда қосулы болса, өзгертуде (?id=) емес
	require_once "../config/carts.php";
	$mc_max = !@$_GET['id'] ? carts::max($company) : 0;
	$mc_list = []; $mc_cur = 0;
	if ($mc_max) {
		$mc_list = carts::open($user_id, $company);
		if (!$mc_list) { // бұрынғы бір ғана төленбеген тапсырыс болса, ол Касса-1 болады
			$mc_old = mysqli_fetch_assoc(db::query("select id from retail_orders where user_id = '$user_id' and company_id = '$company' and paid = 0 and (cart_no is null or cart_no = 0) order by id desc limit 1"));
			if ($mc_old) { db::query("UPDATE `retail_orders` SET `cart_no` = 1 WHERE `id` = '".(int)$mc_old['id']."'"); $mc_list = carts::open($user_id, $company); }
		}
		// ?cart=new жаңа касса ашады; ?cart=N сол кассаны ашады (нөмір адрес жолында қалады,
		// сондықтан әр браузер вкладкасы өз кассасында тұрады, бір-біріне кедергі жасамайды)
		if (@$_GET['cart'] === 'new') {
			$mc_no = carts::free_no($mc_list, $mc_max);
			if ($mc_no) { carts::create($user_id, $company, $branch, $mc_no); $_SESSION['cart_no'] = $mc_no; header('location: /cashbox/?cart='.$mc_no); }
			else header('location: /cashbox/');
			exit();
		}
		if (!$mc_list) { carts::create($user_id, $company, $branch, 1); $mc_list = carts::open($user_id, $company); }
		$mc_cur = isset($_GET['cart']) ? (int)$_GET['cart'] : (int)@$_SESSION['cart_no'];
		if (!isset($mc_list[$mc_cur])) { reset($mc_list); $mc_cur = (int)key($mc_list); if (isset($_GET['cart'])) { header('location: /cashbox/?cart='.$mc_cur); exit(); } } // төленген/жабылған касса болса, біріншісіне
		// Бір тапсырыс = бір точка (2026-12-05). Әр касса өз точкасын есте сақтайды (retail_orders.branch_id).
		// Точка чипі басылса (?mb=): касса бос болса — точкасы ауысады; тағамы бар болса — сол точканың ашық кассасына
		// не жаңа бос кассаға өтеміз; бос орын жоқ болса — ауыстырмаймыз.
		if (bmenu::$on && !bmenu::$lock) {
			$mc_b = (int)$mc_list[$mc_cur]['branch_id'];
			$mb = isset($_GET['mb']) && isset(bmenu::$list[(int)$_GET['mb']]) ? (int)$_GET['mb'] : 0;
			if ($mb && $mb != $mc_b) {
				$mc_go = $mc_cur;
				if (!(int)$mc_list[$mc_cur]['cnt']) db::query("UPDATE `retail_orders` SET `branch_id` = '$mb' WHERE `id` = '".(int)$mc_list[$mc_cur]['id']."' and paid = 0");
				else {
					$mc_go = 0;
					foreach ($mc_list as $n => $d) if ((int)$d['branch_id'] == $mb && (!$mc_go || !(int)$d['cnt'])) { $mc_go = $n; if (!(int)$d['cnt']) break; }
					if (!$mc_go && ($n = carts::free_no($mc_list, $mc_max))) {
						carts::create($user_id, $company, $mb, $n); $mc_go = $n;
						$_SESSION['bm_toast'] = bmenu::$list[$mb].' '.t::w('for', 'үшін').' '.t::w('Kassa', 'Касса').'-'.$n.' '.t::w('opened', 'ашылды');
					}
					if (!$mc_go) { $mc_go = $mc_cur; bmenu::remember($mc_b); $_SESSION['bm_toast'] = t::w('Finish this order first', 'Алдымен осы тапсырысты аяқтаңыз'); }
				}
				$_SESSION['cart_no'] = $mc_go;
				header('location: /cashbox/?cart='.$mc_go); exit();
			}
			if (isset(bmenu::$list[$mc_b])) bmenu::$br = $mc_b; // мәзір — осы кассаның точкасынан
			elseif (!(int)$mc_list[$mc_cur]['cnt']) db::query("UPDATE `retail_orders` SET `branch_id` = '".(int)bmenu::$br."' WHERE `id` = '".(int)$mc_list[$mc_cur]['id']."' and paid = 0");
			bmenu::remember(bmenu::$br);
			$branch = bmenu::$br;
		}
		$_SESSION['cart_no'] = $mc_cur;
		if (!isset($_GET['cart'])) { header('location: /cashbox/?cart='.$mc_cur); exit(); } // әр вкладка өз кассасына бекітіледі
		$cashbox = db::query("select * from retail_orders where id = '".(int)$mc_list[$mc_cur]['id']."'");
	} elseif (@$_GET['id']) {
		$cashbox_id = $_GET['id'];
		$cashbox = db::query("select * from retail_orders where id = '$cashbox_id'");
	} else $cashbox = db::query("select * from retail_orders where user_id = '$user_id' and paid = 0 order by id desc limit 1");
	if (mysqli_num_rows($cashbox)) {
		$cashbox_d = mysqli_fetch_assoc($cashbox);
		if (@$_GET['type'] == 'ubd' && in_array((int)$cashbox_d['order_status'], [4, 5, 6, 10])) { header('location: /orders/'); exit(); } // жабық тапсырыс өзгертілмейді
		$cashbox_id = $cashbox_d['id'];
	} else {
		$cashbox_id = (mysqli_fetch_assoc(db::query("SELECT * FROM `retail_orders` order by id desc")))['id'] + 1;
		$ins = db::query("INSERT INTO `retail_orders`(`id`, `user_id`, `company_id`, `branch_id`) VALUES ('$cashbox_id', '$user_id', '$company', '$branch')");
	}
	// тапсырысты өзгертуде мәзір сол тапсырыстың точкасынан
	if (bmenu::$on && @$_GET['id'] && isset(bmenu::$list[(int)@$cashbox_d['branch_id']])) bmenu::$br = (int)$cashbox_d['branch_id'];
	$cashboxp = db::query("select * from retail_orders_products where order_id = '$cashbox_id' order by ins_dt asc");
	$number = 0; $total = 0;




	// 
	$catalog_id = @mysqli_fetch_assoc(db::query("select * from product_catalog where company_id = '$company' and arh is null".bmenu::sql()." order by ".bmenu::cat_order()." limit 1"))['id'];
	if (@$_SESSION['catalog_id'] && (!bmenu::$on || mysqli_num_rows(db::query("select id from product_catalog where id = '".(int)$_SESSION['catalog_id']."' and company_id = '$company'".bmenu::sql())))) $catalog_id = $_SESSION['catalog_id'];


	// site setting
	$menu_name = 'cashbox';
	$site_set['swiper'] = true;
	$css = ['cashbox', 'usr_info', 'stop'];
	$js = ['cashbox'];
	if ($mc_max) { $css[] = 'carts'; $js[] = 'carts'; }
	$lc_on = loyalty::on() && loyalty::any($company); // кэшбэк не сыйлық қосулы болса ғана
	if ($lc_on) { $css[] = 'loyalty'; $js[] = 'loyalty'; }
	// Акциялар: админ жасаған % жеңілдік (бүгін белсенділері). Өзгертуде бұрынғы акция өшірілсе де тізімде қалады.
	require_once "../config/promo.php";
	require_once "../config/receipt.php";
	$rc_kinds = implode(',', receipt::kinds($company, (int)@$user_right['branch_id'])); // «...чек шығару»: қосулы чек түрлері (админ ▸ Чек)
	$pr_list = promo::active($company, (int)@$user_right['branch_id']); // 2+ точка: точканың акциялары
	$pr_cur = promo::on() ? (int)@$cashbox_d['promo_id'] : 0;
	if ($pr_cur && !in_array($pr_cur, array_map('intval', array_column($pr_list, 'id')))) $pr_list[] = ['id' => $pr_cur, 'name' => $cashbox_d['promo_name'], 'percent' => $cashbox_d['promo_percent']];
	if ($pr_list) { $css[] = 'promo'; $js[] = 'promo'; }
?>
<? include "../block/header.php"; ?>

	<div class="bl_c">

		<div class="hup_bl">

			<div class="hup_r">
				<div class="hup_search">
					<i class="fal fa-search hup_search_icon"></i>
					<? // Іздеу өрісінде анимациямен көрсетілетін тауар атаулары (кездейсоқ 30)
						$hints = [];
						$hq = db::query("select p.name_kz, p.name_ru from product p inner join product_catalog c on c.id = p.catalog_id where c.company_id = '$company' and c.arh is null and p.arh = 0".bmenu::sql('p.')." order by rand() limit 30");
						while ($hq && ($hr = mysqli_fetch_assoc($hq))) { $hn = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($lang == 'ru' && $hr['name_ru'] ? $hr['name_ru'] : $hr['name_kz'])))); if ($hn !== '') $hints[] = $hn; }
					?>
					<input type="search" class="hup_search_inp" placeholder="<?=t::w('Search products', 'Тауар іздеу (атауы немесе бағасы бойынша)...')?>" data-hint-pre="<?=htmlspecialchars(t::w('Search hint prefix', 'Іздеу:'))?>" data-hints="<?=htmlspecialchars(json_encode($hints, JSON_UNESCAPED_UNICODE))?>" autocomplete="off" data-cashbox-id="<?=$cashbox_id?>">
					<div class="hup_search_clear dsp_n"><i class="fal fa-times"></i></div>
				</div>
				<div class="">
					<div class="hup_rct">
						<? $catalog = db::query("select * from product_catalog where company_id = '$company' and type = 'main' and arh is null".bmenu::sql()." order by ".bmenu::cat_order()); ?>
						<? while ($catalog_d = mysqli_fetch_assoc($catalog)): ?>
							<? if ($catalog_d['id'] == $catalog_id) $cc_act = $catalog_d['color']; ?>
							<div class="hup_rcti catalog_ubd <?=($catalog_d['id']==$catalog_id?'hup_rcti_act':'')?>" data-cashbox-id="<?=$cashbox_id?>" data-id="<?=$catalog_d['id']?>"  style="background:<?=$catalog_d['color']?>"><?=$catalog_d['name_'.$lang]?></div>
						<? endwhile ?>
					</div>
				</div>
				<div class="">
					<div class="hup_rcb"<?=(!empty($cc_act) ? ' style="--cc:'.htmlspecialchars($cc_act).'"' : '')?>>
						<? // $product = db::query("select * from product where catalog_id = '$catalog_id' order by number asc"); ?>
						<? $product = db::query("select * from product where catalog_id = '$catalog_id' and arh = 0".bmenu::sql()." order by name_kz asc"); ?>
						<? while ($product_d = mysqli_fetch_assoc($product)): ?>
							<? $stp_k = $stp[(int)$product_d['id']] ?? 0; $kgp = @$product_d['unit'] === 'kg' && bt::$type && bt_has('weight_kg'); ?><div class="hup_rcbi <?=($stp_k ? 'cashbox_stop hup_rcbi_stop' : 'cashbox_add')?>" data-oid="<?=$cashbox_id?>" data-id="<?=$product_d['id']?>"<?=($stp_k ? ' data-stop="'.$stp_k.'"' : '')?><?=($kgp ? ' data-kg="'.(int)$product_d['price'].'" data-nm="'.htmlspecialchars(strip_tags((string)$product_d['name_kz'])).'"' : '')?><?=(!empty($product_d['description']) ? ' data-desc="'.htmlspecialchars($product_d['description']).'"' : '')?>>
								<div class=""><?=(!empty($product_d['img']) ? '<img class="kph_img" loading="lazy" alt="" src="'.(preg_match('~^https?://~', $product_d['img']) ? htmlspecialchars($product_d['img']) : $pr_img_url.rawurlencode($product_d['img'])).'" onerror="this.remove()">' : '')?><?=$product_d['name_kz']?></div>
								<div class=""><?=$product_d['price']?> тг<?=($kgp ? '/'.t::w('kg', 'кг') : '')?><?=($stp_k ? ' <span class="cb_stop">'.t::w('Stop', 'Стоп').'</span>' : '')?></div>
							</div>
						<? endwhile ?>
					</div>
				</div>
			</div>

			<div class="cash_bl1">

				<? // Точка бойынша бөлек мәзір: точка чиптері Касса-N табтарының жанында. Точкасы бекітулі оператор тек өз точкасын (құлыппен) көреді — ауыстыру үшін админ ▸ Жұмысшылар ▸ Точка: «Барлық точка».
					$bm_show = bmenu::$on && count(bmenu::$list) > 1; ?>
				<? if ($bm_show): ?>
					<style>
						.bm_bar{ display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
						.bm_i{ flex-shrink: 0; display: flex; align-items: center; gap: 8px; height: 44px; padding: 0 16px; border-radius: 10px; border: 2px solid transparent; background: var(--bp-pill, #f1f3f0); color: var(--bp-text, #1c1f1d); font-size: 15px; font-weight: 600; white-space: nowrap; text-decoration: none; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
						a.bm_i:hover{ background: var(--bp-pill-h, #ececec); }
						.bm_i i{ color: var(--bp-muted, #767c78); }
						.bm_act, .bm_act:hover{ background: #e3f5ec; border-color: var(--bp-green, #10a96a); color: var(--bp-green, #10a96a); }
						.bm_act i{ color: var(--bp-green, #10a96a); }
						.bm_off{ opacity: .45; cursor: not-allowed; }
						.ctab_br{ font-style: normal; font-size: 11px; font-weight: 600; padding: 1px 6px; border-radius: 6px; background: #e3f5ec; color: var(--bp-green, #10a96a); white-space: nowrap; }
						.bm_sep{ flex-shrink: 0; width: 1px; height: 28px; margin: 0 4px; background: var(--bp-line, #e6e8e4); }
						.bm_only{ display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-bottom: 1px solid var(--bp-line, #e6e8e4); overflow-x: auto; overflow-y: hidden; scrollbar-width: thin; -webkit-overflow-scrolling: touch; }
					</style>
				<? endif ?>
				<? // multi_cart өшік, кассалар тек точка үшін (carts::auto): табтар екінші касса ашылғанда ғана, «+» жоқ
					$mc_auto = $mc_max && carts::auto($company);
					$mc_tabs = $mc_max && (!$mc_auto || count($mc_list) > 1);
					$mc_full = $mc_max && (int)@$mc_list[$mc_cur]['cnt'] && !carts::free_no($mc_list, $mc_max);
				?>
				<? if ($mc_tabs || $bm_show): ?>
					<? // Касса қатарлары: себеттің үстінде. Себет фонда жаңарғанда бұл да жаңарады (тағам саны) ?>
					<div class="<?=($mc_tabs ? 'ctab_bar' : 'bm_only')?>">
						<? if ($bm_show): ?>
							<div class="bm_bar">
								<? foreach (bmenu::$list as $bm_id => $bm_n): ?>
									<? // басқа точканың кассасы бар ма (тағамы бар кассадан сонда өтеміз)
										$bm_has = false; foreach ($mc_list as $d) if ((int)$d['branch_id'] == $bm_id) $bm_has = true; ?>
									<? if (bmenu::$lock): if ($bm_id == bmenu::$br): ?><span class="bm_i bm_act" title="<?=htmlspecialchars(t::w('Branch is fixed for this operator', 'Бұл операторға точка бекітілген'))?>"><i class="fal fa-lock"></i><?=htmlspecialchars($bm_n)?></span><? endif ?>
									<? elseif ($bm_id == bmenu::$br || @$_GET['id']): ?><span class="bm_i<?=($bm_id == bmenu::$br ? ' bm_act' : '')?>"><i class="fal fa-store"></i><?=htmlspecialchars($bm_n)?></span>
									<? elseif ($mc_full && !$bm_has): ?><span class="bm_i bm_off" data-msg="<?=htmlspecialchars(t::w('Finish this order first', 'Алдымен осы тапсырысты аяқтаңыз'))?>"><i class="fal fa-store"></i><?=htmlspecialchars($bm_n)?></span>
									<? else: ?><a class="bm_i" href="/cashbox/?mb=<?=$bm_id?><?=($mc_cur ? '&cart='.$mc_cur : '')?>"><i class="fal fa-store"></i><?=htmlspecialchars($bm_n)?></a><? endif ?>
								<? endforeach ?>
							</div>
							<? if ($mc_tabs): ?><span class="bm_sep"></span><? endif ?>
						<? endif ?>
						<? if ($mc_tabs): ?>
						<? foreach ($mc_list as $mc_no => $mc_d): ?>
							<a class="ctab <?=($mc_no == $mc_cur ? 'ctab_act' : '')?> <?=((int)$mc_d['cnt'] ? '' : 'ctab_empty')?>" href="/cashbox/?cart=<?=$mc_no?>"><span><?=t::w('Kassa', 'Касса')?>-<?=$mc_no?></span><? if ($bm_show && isset(bmenu::$list[(int)$mc_d['branch_id']])): ?><em class="ctab_br"><?=htmlspecialchars(bmenu::$list[(int)$mc_d['branch_id']])?></em><? endif ?><b class="ctab_n"><?=(int)$mc_d['cnt']?></b><? if (!(int)$mc_d['cnt'] && count($mc_list) > 1): ?><i class="ctab_x" data-no="<?=$mc_no?>" title="<?=htmlspecialchars(t::w('Close kassa', 'Кассаны жабу'))?>">&times;</i><? endif ?></a>
						<? endforeach ?>
						<? if (!$mc_auto && count($mc_list) < $mc_max): ?>
							<a class="ctab_add" href="/cashbox/?cart=new" target="_blank" title="<?=htmlspecialchars(t::w('Open new kassa', 'Жаңа касса ашу'))?>"><i class="fal fa-plus"></i></a>
						<? endif ?>
						<? if (!$mc_auto): ?><span class="ctab_cnt"><?=count($mc_list)?>/<?=$mc_max?></span><? endif ?>
						<? endif ?>
					</div>
				<? endif ?>
				<? if ($bm_toast = @$_SESSION['bm_toast']): unset($_SESSION['bm_toast']); ?>
					<script>window.addEventListener('load', function () { if (window.mess) mess(<?=json_encode($bm_toast, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)?>) })</script>
				<? endif ?>

				<div class="cash_bl1_l">
					<div class="uc_uh">
						<div class="uc_uh2">
							<div class="uc_uiln"><?=t::w('Name', 'Атауы')?></div>
							<div class="uc_uil">
								<div class="uc_uilf1">
									<div class="uc_uilf1c">
										<div class="uc_uh_other"><?=t::w('Price x qty', 'Бағасы x саны')?></div>
									</div>
								</div>
								<div class="uc_uilf2"></div>
							</div>
						</div>
						<!-- <div class="uc_uh_cn"></div> -->
					</div>
				</div>

				<div class="cash_bl1_r">
					<div class="cash_bl1_rc">
						<div class="uc_u <?=($view_pr?'uc_u2':'')?>">
							<div class="uc_uc lazy_c">
								<? if (mysqli_num_rows($cashboxp) != 0): ?>
									<? while ($sel_d = mysqli_fetch_assoc($cashboxp)): ?>
										<? $number++; $sum = $sel_d['quantity'] * $sel_d['price']; $total = $total + $sum; ?>
										<? $product_d = product::product($sel_d['product_id']); ?>
	
										<? $kg_w = (float)@$sel_d['weight']; // Опт: кг тағам (quantity = 1, price = жол сомасы) ?>
										<div class="uc_ui uc_ui2" data-id="<?=$sel_d['id']?>" data-item-id="<?=$product_d['id']?>" data-pr="<?=$sel_d['price']?>" data-qn="<?=$sel_d['quantity']?>" data-sum="<?=$sum?>">
											<div class="uc_uiln">
												<!-- <div class="uc_ui_img lazy_img" data-src="/assets/uploads/products/<?=$pitem_d['img']?>">
													<?=($pitem_d['img']!=null?'':'<i class="fal fa-box"></i>')?>
												</div> -->
												<div class="uc_uinu">
													<div class="uc_ui_name"><?=$number?>. <?=$product_d['name_ru']?></div>
												</div>
											</div>
											<div class="uc_uil">
												<div class="uc_uilf1">
													<div class="uc_uilf1c" data-qn="<?=$sel_d['quantity']?>">
														<!-- <div class="uc_uin_other">
															<input type="tel" class="uc_uin_calc_q cashbox_pr" value="<?=$sel_d['price']?>" data-lenght="1" />
														</div> -->
														<!-- <div class="uc_uin_other" data-max="<?=$quantity?>">
															<input type="tel" class="uc_uin_calc_q fr_number3 cashbox_qn" value="<?=$sel_d['quantity']?>" data-lenght="1" />
														</div> -->
														<div class="uc_uin_other fr_price cashbox_pr"><?=($kg_w > 0 ? (int)$product_d['price'] : $sel_d['price'])?></div>
														<? if ($kg_w > 0): ?><div class="uc_uin_other cashbox_qn cashbox_kg" data-id="<?=$sel_d['id']?>" data-kg="<?=(int)$product_d['price']?>" data-w="<?=rtrim(rtrim(number_format($kg_w, 3, '.', ''), '0'), '.')?>" data-nm="<?=htmlspecialchars(strip_tags((string)$product_d['name_kz']))?>"><i class="far fa-weight-hanging"></i> <?=rtrim(rtrim(number_format($kg_w, 3, ',', ''), '0'), ',')?> <?=t::w('kg', 'кг')?></div>
														<? else: ?><div class="uc_uin_other cashbox_qn">х <?=$sel_d['quantity']?> шт</div><? endif ?>
													</div>
													<div class="uc_uin_other fr_price cashbox_sum"><?=$sum?></div>
												</div>
												<div class="uc_uilf2">
													<? if ($kg_w > 0): ?>
														<div class="uc_uin_cn cashbox_remove" data-id="<?=$sel_d['id']?>"><i class="far fa-trash-alt"></i></div>
													<? else: ?>
													<div class="uc_uin_cn cashbox_plus" data-id="<?=$sel_d['id']?>"><i class="far fa-plus"></i></div>
													<? if ($sel_d['quantity'] == 1): ?>
														<div class="uc_uin_cn cashbox_remove" data-id="<?=$sel_d['id']?>"><i class="far fa-trash-alt"></i></div>
														<div class="uc_uin_cn cashbox_minus dsp_n" data-id="<?=$sel_d['id']?>"><i class="far fa-minus"></i></div>
													<? else: ?>
														<div class="uc_uin_cn cashbox_remove dsp_n" data-id="<?=$sel_d['id']?>"><i class="far fa-trash-alt"></i></div>
														<div class="uc_uin_cn cashbox_minus " data-id="<?=$sel_d['id']?>"><i class="far fa-minus"></i></div>
													<? endif ?>
													<? endif ?>

												</div>
											</div>
										</div>
									<? endwhile ?>
								<? else: ?> 
									<div class="ds_nr" Пустой список><p><?=t::w('Empty list', 'Бос тізім')?></p></div>
								<? endif ?>
							</div>
						</div>
					</div>
				</div>

				<div class="cash_bl1_rb <?=($total==0?'dsp_n':'')?>">
					<div class="cash_bl1_rbl">
						<div class="cash_bl1_rblin"><?=t::w('Total:', 'Қорытынды:')?></div>
						<div class="cash_bl1_rblip cashbox_total fr_price" data-total="<?=$total?>"><?=$total?></div>
					</div>
					<div class="cash_bl1_rbr">
						<div class="btn cashbox_pay" data-id="<?=$cashbox_id?>"><i class="far fa-check"></i><span><?=(@$_GET['id'] ? t::w('Edit', 'Өзгерту') : t::w('Save', 'Сақтау'))?></span></div>
					</div>
				</div>

			</div>

		</div>

	</div>

<? include "../block/footer.php"; ?>

	<!--  -->
	<!-- Жеткізу картасы: экран ортасында ашылады -->
	<div class="dlv_map_pop">
		<div class="dlv_map_bg"></div>
		<div class="dlv_map_box">
			<div class="dlv_map_head">
				<h4><?=t::w('Delivery map', 'Жеткізу картасы')?></h4>
				<div class="btn btn_dd dlv_map_close"><i class="fal fa-times"></i></div>
			</div>
			<? // Көшелер / аудандар: company_delivery_zone кестесінен (кесте жоқ болса бос)
				$dz_list = [];
				if (mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_delivery_zone'"))) {
					$dz_br = mysqli_num_rows(db::query("SHOW COLUMNS FROM company_delivery_zone LIKE 'branch_id'")) > 0; // точкаға байланған ба
					$dz = db::query("select id, name, price".($dz_br ? ", branch_id" : "")." from company_delivery_zone where company_id = '".(int)$company."' order by sort asc, name asc");
					while ($dz_d = mysqli_fetch_assoc($dz)) $dz_list[] = $dz_d;
				}
			?>
			<div class="dlv_map_body">
				<div class="dz_search"><i class="fal fa-search"></i><input type="text" class="dz_q" placeholder="<?=t::w('Search street', 'Көшені іздеу')?>"></div>
				<div class="dz_grid">
					<? foreach ($dz_list as $dz_d): ?>
						<div class="dz_i" data-price="<?=(int)$dz_d['price']?>" data-branch="<?=(int)@$dz_d['branch_id']?>" data-name="<?=htmlspecialchars($dz_d['name'])?>"><span><?=htmlspecialchars($dz_d['name'])?></span><b><?=number_format((int)$dz_d['price'], 0, '', ' ')?> тг</b></div>
					<? endforeach ?>
					<div class="dz_empty <?=($dz_list ? 'dsp_n' : '')?>"><i class="fal fa-map-marked-alt"></i><span class="dz_empty_0"><?=t::w('No streets yet', 'Бұл точкаға көше әлі қосылмаған')?></span><span class="dz_empty_q dsp_n" data-tpl="<?=htmlspecialchars(t::w('Street not found', '«%s» бойынша көше табылмады'))?>"></span></div>
				</div>
			</div>
		</div>
	</div>

	<div class="pop_bl pop_bl2 cashbox_pay_block">
		<div class="pop_bl_a cashbox_pay_back"></div>

		<div class="pop_usr_info " >
			<div class="head_c">
				<h4><?=t::w('Customer info', 'Тұтынушы жайлы')?></h4>
				<div class="btn btn_dd ui_close"><i class="fal fa-times"></i></div>
			</div>
			<div class="pop_usr_info_c"></div>
		</div>

		<div class="pop_bl_c">
			<div class="head_c">
				<h4><?=t::w('Save', 'Сақтау')?></h4>
				<div class="btn btn_dd cashbox_pay_back"><i class="fal fa-times"></i></div>
			</div>
			<div class="pop_bl_cl">
				<div class="form_c">
				<div class="pay_main">

					<? // Точкалар: біреу ғана болса таңдау көрсетілмейді, сол точка автоматты жазылады
						$branch_list = [];
						$уbranch = db::query("select * from company_branch where company_id = '$company' order by number asc");
						while ($branch_d = mysqli_fetch_assoc($уbranch)) $branch_list[] = $branch_d;
						$sel_branch = $branch;
						$is_edit = !empty($cashbox_d['paid']); // «Өзгерту»: тапсырыстың бұрынғы мәндері таңдалып тұрады
						if ($is_edit && @$cashbox_d['branch_id']) $sel_branch = $cashbox_d['branch_id'];
						if (count($branch_list) == 1) $sel_branch = $branch_list[0]['id'];
						if (bmenu::$on) $sel_branch = $is_edit && @$cashbox_d['branch_id'] ? $cashbox_d['branch_id'] : bmenu::$br; // бөлек мәзір: тапсырыс мәзірдің точкасына
						// company.show_branch = 0 болса точка таңдауы жасырылады, кассирдің өз точкасы қойылады (баған жоқ не бос болса — көрінеді)
						$branch_hide = count($branch_list) < 2 || bmenu::$on || (isset($cmp['show_branch']) && $cmp['show_branch'] !== null && (int)$cmp['show_branch'] === 0);
						if ($branch_hide && !$sel_branch && $branch_list) $sel_branch = $branch_list[0]['id'];
						// 2026-12-07: әр точканың тапсырыс түрлері мен бизнес түрі (company_branch, NULL = компанияныкі). Точка бекітулі болса — сол точканікі;
						// таңдауға болса — компанияныкі (барлық точканың бірігуі), точка чипі басылғанда JS (ot_sync) сол точканың түрлерін ғана қалдырады
						$ot_br = class_exists('bt', false) && bt::ot_ok();
						if (class_exists('bt', false)) {
							if ($branch_hide && $sel_branch) { if ($ot_br) $cmp = bt::ot($company, $sel_branch, $cmp); bt::load($company, $sel_branch); }
							else bt::load($company, 0);
						}
						$ot_of = function ($bd) use ($ot_br, $company, $cmp) {
							if (!$ot_br) return '';
							$x = bt::ot($company, $bd['id'], $cmp); $l = [];
							foreach ([1 => 'delivery', 2 => 'yourself', 4 => 'coffee', 3 => 'service'] as $tid => $k) if ((int)@$x[$k]) $l[] = $tid;
							return ' data-ot="'.implode(',', $l).'" data-otd="'.(int)@$x['type_def'].'"';
						};
					?>
					<div class="form_im form_imss sel_branch <?=($branch_hide ? 'dsp_n' : '')?>" data-val="<?=$sel_branch?>">
						<div class="form_span"><?=t::w('Branch:', 'Точка:')?></div>
						<? foreach ($branch_list as $branch_d): ?>
							<div class="form_im_slo " >
								<div class="form_im_slo_i <?=($sel_branch == $branch_d['id']?'form_im_slo_act':'')?>"  data-type="<?=$branch_d['id']?>" data-pay="<?=htmlspecialchars((string)@$branch_d['pay_types'])?>" data-pay-def="<?=htmlspecialchars((string)@$branch_d['pay_default'])?>"<?=$ot_of($branch_d)?>><?=$branch_d['name']?></div>
							</div>
						<? endforeach ?>
					</div>

					<? // Заказ түрі: компанияда қосулы түрлер, стандарты company.type_def (1 Жеткізу, 2 Собой, 4 Кафе, 3 Сервис)
						$type_on = [];
						foreach ([1 => 'delivery', 2 => 'yourself', 4 => 'coffee', 3 => 'service'] as $t_id => $t_col) if (@$cmp[$t_col]) $type_on[] = $t_id;
						$type_def = (int)@$cmp['type_def'];
						if (!in_array($type_def, $type_on)) $type_def = $type_on ? $type_on[0] : 1;
						$type_first = $type_def; // компанияның стандарты бірінші тұрады
						if (!empty($cashbox_d['paid']) && in_array((int)@$cashbox_d['order_type'], $type_on)) $type_def = (int)$cashbox_d['order_type'];
					?>
					<div class="form_im form_imss sel_type" data-val="<?=$type_def?>">
						<div class="form_span"><?=t::w('Order type:', 'Заказ түрі:')?></div>
						<? // Бір блок ішінде ауысатын батырмалар: --n саны, --i таңдалғанның орны
							$tp_on = []; foreach ([1 => 'delivery', 2 => 'yourself', 4 => 'coffee', 3 => 'service'] as $tk => $tn) if ($cmp[$tn]) $tp_on[] = $tk;
							$tp_i = array_search((int)$type_def, $tp_on); if ($tp_i === false) $tp_i = 0;
						?>
						<div class="tp_seg" style="--n:<?=max(1, count($tp_on))?>; --i:<?=$tp_i?>;"><span class="tp_seg_sl"></span>
						<? if ($cmp['delivery']): ?>
							<div class="form_im_slo<?=($type_first == 1 ? ' sel_type_def' : '')?>">
								<div class="form_im_slo_i <?=($type_def == 1 ? 'form_im_slo_act' : '')?>"  data-type="1"><i class="far fa-car tp_ico"></i><span><?=t::w('Delivery', 'Жеткізу')?></span></div>
							</div>
						<? endif ?>
						<? if ($cmp['yourself']): ?>
							<div class="form_im_slo<?=($type_first == 2 ? ' sel_type_def' : '')?>">
								<div class="form_im_slo_i <?=($type_def == 2 ? 'form_im_slo_act' : '')?>"  data-type="2"><i class="far fa-walking tp_ico"></i><span><?=t::w('Takeaway', 'Өзімен')?></span></div>
							</div>
						<? endif ?>
						<? if ($cmp['coffee']): ?>
							<div class="form_im_slo<?=($type_first == 4 ? ' sel_type_def' : '')?>">
								<div class="form_im_slo_i <?=($type_def == 4 ? 'form_im_slo_act' : '')?>"  data-type="4"><i class="far fa-utensils tp_ico"></i><span><?=t::w('Dine-in', 'Залда')?></span></div>
							</div>
						<? endif ?>
						<? if ($cmp['service']): ?>
							<div class="form_im_slo<?=($type_first == 3 ? ' sel_type_def' : '')?>">
								<div class="form_im_slo_i <?=($type_def == 3 ? 'form_im_slo_act' : '')?>" data-type="3" btype_ynd><i class="far fa-backpack tp_ico"></i><span><?=t::w('Service', 'Сервис')?></span></div>
							</div>
						<? endif ?>
						</div>
					</div>

					<? $srv_list = ['Яндекс', 'Глово', 'Волт', 'Басқа']; $srv_cur = trim((string)@$cashbox_d['service']); if ($srv_cur !== '' && !in_array($srv_cur, $srv_list)) $srv_cur = 'Басқа'; ?>
					<div class="form_im form_imss sel_srv dsp_n" data-val="<?=htmlspecialchars($srv_cur)?>">
						<div class="form_span"><?=t::w('Service type:', 'Сервис түрі:')?></div>
						<? foreach ($srv_list as $srv): ?>
							<div class="form_im_slo ">
								<div class="form_im_slo_i <?=($srv_cur == $srv ? 'form_im_slo_act' : '')?>" data-type="<?=$srv?>"><?=($srv == 'Басқа' ? t::w('Other', 'Басқа') : $srv)?></div>
							</div>
						<? endforeach ?>
					</div>

					<? // Үстел (Кафе/Залда түрі, company.table_mode = 1, iiko сияқты): ашық тапсырысы бар үстел «бос емес», басса сол тапсырыс ашылады
						require_once "../config/tables.php";
						if ($cmp['coffee'] && tbl::on($company)):
							$tb_cur = (int)@$cashbox_d['table_id']; $tb_busy = tbl::busy($company, $cashbox_id); ?>
					<div class="form_im form_imss tf_table dsp_n" data-val="<?=$tb_cur?>">
						<div class="form_span"><?=htmlspecialchars(tbl::w('tb:Table'))?>:</div>
						<div class="tb_grid">
							<button type="button" class="tb_btn tb_none<?=(!$tb_cur ? ' tb_act' : '')?>" data-id="0"><?=htmlspecialchars(tbl::w('tb:No table'))?></button>
							<? foreach (tbl::zones(tbl::all($company)) as $zn => $zl): ?>
								<? if ($zn !== ''): ?><div class="tb_zn"><?=htmlspecialchars($zn)?></div><? endif ?>
								<? foreach ($zl as $tb): $tid = (int)$tb['id']; $bz = @$tb_busy[$tid]; ?>
								<button type="button" class="tb_btn<?=($tb_cur == $tid ? ' tb_act' : '')?><?=($bz ? ' tb_busy' : '')?>" data-id="<?=$tid?>" data-name="<?=htmlspecialchars($tb['name'])?>" data-branch="<?=(int)$tb['branch_id']?>"<?=($bz ? ' data-oid="'.(int)$bz['id'].'" data-n="'.htmlspecialchars(fun::onum($bz)).'" data-s="'.(int)$bz['total'].'"' : '')?>>
									<b><?=htmlspecialchars($tb['name'])?></b><?=($bz ? '<small>#'.htmlspecialchars(fun::onum($bz)).' · '.number_format((int)$bz['total'], 0, '.', ' ').'</small>' : ($tb['seats'] ? '<small>'.(int)$tb['seats'].' <i class="fal fa-user"></i></small>' : ''))?>
								</button>
								<? endforeach ?>
							<? endforeach ?>
						</div>
						<span class="dsp_n tb_msg" data-busy="<?=htmlspecialchars(tbl::w('tb:Busy open'))?>"></span>
					</div>
					<? endif ?>

					<div class="tf_phone">
						<div class="form_im ">
							<div class="form_span"><?=t::w('Phone:', 'Нөмір:')?></div>
							<input type="tel" class="form_txt fr_phone btype_phone" data-lenght="11" placeholder="8 (700) 000-00-00" data-val="8<?=$cashbox_d['phone']?>" value="<?=$cashbox_d['phone']?>">
							<i class="fal fa-phone-alt form_icon"></i>
							<div class="ui_open" title="<?=t::w('Customer info', 'Тұтынушы жайлы')?>"><i class="fal fa-user-circle"></i></div>
						</div>
					</div>

					<br>
					
					<div class="tf_address">
						<div class="form_im ">
							<div class="form_span"><?=t::w('Address:', 'Мекен-жай (адрес):')?></div>
							<? // Сақталған адрес: «..., подъезд 10» бөлек өріске бөлінеді (қайта сақтағанда қайталанбайды)
								$ad_full = trim((string)@$cashbox_d['address']); $ad_entr = '';
								if (!empty($cmp['kv']) && preg_match('/^(.*?)[\s,]*(?:подъезд\s*)+(.+)$/u', $ad_full, $am)) { $ad_full = $am[1]; $ad_entr = trim($am[2]); }
								$ad_full = rtrim($ad_full, " ,");
							?>
							<input type="text" class="form_txt btype_address" placeholder="" data-val="<?=htmlspecialchars($ad_full)?>" value="<?=htmlspecialchars($ad_full)?>">
							<i class="fal fa-text form_icon"></i>
						</div>
						<? if (!empty($cmp['kv'])): // company.kv = 1 болса ғана ?>
						<div class="form_im ">
							<div class="form_span"><?=t::w('Block / entrance:', 'Блок / подъезд:')?></div>
							<input type="text" class="form_txt btype_entr" placeholder="" data-val="" value="<?=htmlspecialchars(@$ad_entr)?>">
							<i class="fal fa-building form_icon"></i>
						</div>
						<div class="form_2col">
							<div class="form_im ">
								<div class="form_span"><?=t::w('Floor:', 'Этаж:')?></div>
								<input type="text" class="form_txt btype_floor" placeholder="" value="<?=(preg_match('/(\S+) этаж/u', (string)@$cashbox_d['floor_apt'], $m) ? htmlspecialchars($m[1]) : '')?>">
								<i class="fal fa-layer-group form_icon"></i>
							</div>
							<div class="form_im ">
								<div class="form_span"><?=t::w('Apartment:', 'Квартира:')?></div>
								<input type="text" class="form_txt btype_apt" placeholder="" value="<?=(preg_match('/(\S+) кв/u', (string)@$cashbox_d['floor_apt'], $m) ? htmlspecialchars($m[1]) : '')?>">
								<i class="fal fa-door-closed form_icon"></i>
							</div>
						</div>
						<? endif ?>
					</div>

					<br>

					<div class="opt_btns">
						<div class="opt_btn" data-target=".tf_add"><i class="fal fa-plus"></i> <?=t::w('Additional info', 'Қосымша ақпарат')?></div>
						<div class="opt_btn" data-target=".tf_preorder"><i class="fal fa-plus"></i> <?=t::w('Preorder', 'Предзаказ')?></div>
					</div>

					<div class="tf_add opt_off">
						<div class="form_span add_head"><i class="far fa-comment-alt"></i><span><?=t::w('Additional info', 'Қосымша ақпарат')?><small><?=t::w('Notes if needed', 'Қосымша қажет болса жазыңыз')?></small></span><em class="add_close" title="<?=t::w('Close', 'Жабу')?>"><i class="fal fa-minus"></i></em></div>
						<div class="form_im ">
							<input type="text" class="form_txt btype_add" placeholder="<?=t::w('Notes example', 'Мысалы: Замена пицца или суши')?>" data-val="0">
							<i class="fal fa-text form_icon"></i>
						</div>
					</div>

					<br>

					<? // бизнес түрі: Кондитерская, Кейтеринг — күні бар алдын ала тапсырыс әдепкіде ашық, Кейтерингте қонақ саны ?>
					<? if (bt::$type && bt_has('guests')): ?>
					<div class="tf_guests">
						<div class="form_im ">
							<div class="form_span"><?=bt::w('bt:Guests')?>:</div>
							<input type="number" min="1" max="5000" inputmode="numeric" class="form_txt btype_guests" data-lbl="<?=htmlspecialchars(bt::w('bt:Guests'))?>" value="<?=(preg_match('/^[^:,]+:\s*(\d+)/u', (string)@$cashbox_d['additional'], $gm) ? (int)$gm[1] : '')?>">
							<i class="fal fa-users form_icon"></i>
						</div>
					</div>
					<br>
					<? endif ?>
					<div class="tf_preorder<?=(bt::$type && bt_has('preorder_date') ? '' : ' opt_off')?>">
						<? // Жұмыс күні 06:00-де ауысады: түнгі 00:00–06:00 аралығында «Бүгін» әлі кешегі күн, «Ертең» — бүгінгі күн
							$pre_bt = strtotime(date('Y-m-d', time() - 6 * 3600)); ?>
						<div class="form_im form_imss sel_pre_day">
							<div class="form_span pre_head"><i class="far fa-clock"></i><span><?=(bt::$type && bt_has('guests') ? bt::w('bt:Event date') : t::w('Preorder', 'Предзаказ'))?><small><?=t::w('Pre-order for a set time', 'Алдын-ала тапсырыс, уақытын таңдаңыз')?></small></span><em class="pre_close" title="<?=t::w('Close', 'Жабу')?>"><i class="fal fa-minus"></i></em></div>
							<div class="form_im_slo "><div class="form_im_slo_i form_im_slo_act" data-type="<?=date('Y-m-d', $pre_bt)?>"><b><?=t::w('Today', 'Бүгін')?></b><small><?=date('d.m', $pre_bt)?></small></div></div>
							<div class="form_im_slo "><div class="form_im_slo_i" data-type="<?=date('Y-m-d', strtotime('+1 day', $pre_bt))?>"><b><?=t::w('Tomorrow', 'Ертең')?></b><small><?=date('d.m', strtotime('+1 day', $pre_bt))?></small></div></div>
							<div class="form_im_slo "><div class="form_im_slo_i sel_pre_other" data-type="other"><b><i class="fal fa-calendar-alt"></i>&nbsp; <?=t::w('Another day', 'Басқа күн')?></b><small><?=t::w('up to 7 days', '7 күнге дейін')?></small></div></div>
						</div>
						<div class="pre_dt_row">
							<div class="form_im pre_date_im dsp_n">
								<? // Басқа күн: браузер күнтізбесі емес, келесі 6 күн батырмамен (ең көбі 1 апта алдыға) ?>
								<input type="hidden" class="pre_date" min="<?=date('Y-m-d', $pre_bt)?>" max="<?=date('Y-m-d', strtotime('+7 day', $pre_bt))?>" value="<?=date('Y-m-d', strtotime('+2 day', $pre_bt))?>">
								<div class="pre_days">
									<? $wd = [1 => 'Дс', 2 => 'Сс', 3 => 'Ср', 4 => 'Бс', 5 => 'Жм', 6 => 'Сб', 7 => 'Жс']; ?>
									<? for ($pd_i = 2; $pd_i <= 7; $pd_i++): $pd_t = strtotime('+'.$pd_i.' day', $pre_bt); ?>
										<div class="pre_day_i <?=($pd_i == 2 ? 'pre_day_act' : '')?>" data-date="<?=date('Y-m-d', $pd_t)?>"><small><?=$wd[(int)date('N', $pd_t)]?></small><b><?=date('d', $pd_t)?></b><small><?=date('m', $pd_t)?></small></div>
									<? endfor ?>
								</div>
							</div>
							<div class="pre_time_im">
								<? // Уақыт: тәулік бөлігі (Таңғы / Түскі / Кешкі) + 30 минут сайынғы слоттар ?>
								<input type="hidden" class="pre_time" value="">
								<div class="pre_tm_head"><span><?=t::w('Time', 'Уақыты')?></span><b class="pre_tm_val">--:--</b></div>
								<? $pre_parts = [[8, 12, t::w('Morning', 'Таңғы')], [12, 17, t::w('Afternoon', 'Түскі')], [17, 24, t::w('Evening', 'Кешкі')], [0, 6, t::w('Night', 'Түнгі')]]; // Түнгі 00–06 сол күнге жатады (келесі күнтізбе күні) ?>
								<div class="pre_parts" data-p="">
									<? foreach ($pre_parts as $pp_i => $pp): ?><div class="pre_pt" data-p="<?=$pp_i?>"><b><?=$pp[2]?></b><small><?=sprintf('%02d', $pp[0])?>–<?=sprintf('%02d', $pp[1])?></small></div><? endforeach ?>
								</div>
								<div class="pre_slots">
									<? foreach ($pre_parts as $pp_i => $pp): for ($m = $pp[0] * 60; $m < $pp[1] * 60; $m += 30): $pt = sprintf('%02d:%02d', intdiv($m, 60), $m % 60); ?><div class="pre_s" data-p="<?=$pp_i?>" data-t="<?=$pt?>"><?=$pt?></div><? endfor; endforeach ?>
								</div>
							</div>
						</div>
						<div class="pre_note dsp_n"><?=t::w('Preorder note', 'Басқа күнге: тапсырыс сақталады, бірақ бүгінгі тізімге түспейді, «Предзаказдар» бөлімінде тұрады.')?></div>
						<input type="hidden" class="btype_preorder" data-val="0" value="">
					</div>

					<br>

					<? // Жеткізу: дайын сомалар батырмамен, басқа сома керек болса «+» арқылы өріс ашылады
						$dlv_list = [0, 500, 700, 800, 1000, 1200, 1500, 2000];
						$dlv_cur = (int)$cashbox_d['pay_delivery'];
						$dlv_custom = !in_array($dlv_cur, $dlv_list);
					?>
					<div class="tf_dlv">
					<div class="form_im form_imss sel_dlv" data-val="<?=$dlv_cur?>">
						<div class="form_span"><?=t::w('Delivery (courier)', 'Жеткізу (курьер)')?></div>
						<? foreach ($dlv_list as $dlv): ?>
							<div class="form_im_slo ">
								<div class="form_im_slo_i <?=(!$dlv_custom && $dlv_cur == $dlv ? 'form_im_slo_act' : '')?>" data-type="<?=$dlv?>"><?=number_format($dlv, 0, '', ' ')?> тг</div>
							</div>
						<? endforeach ?>
						<div class="form_im_slo ">
							<div class="form_im_slo_i sel_dlv_add <?=($dlv_custom ? 'form_im_slo_act' : '')?>" data-type="add"><i class="fal fa-plus"></i>&nbsp; <?=t::w('Other', 'Басқа')?></div>
						</div>
						<div class="form_im_slo ">
							<div class="form_im_slo_i dlv_map" title="<?=t::w('Map', 'Карта')?>"><i class="far fa-map-marked-alt"></i></div>
						</div>
					</div>
					<div class="form_im dlv_inp <?=($dlv_custom ? '' : 'dsp_n')?>">
						<input type="tel" class="form_txt fr_price btype_delivery" placeholder="<?=t::w('Other amount', 'Басқа сома')?>" data-val="<?=$cashbox_d['pay_delivery']?>" value="<?=$cashbox_d['pay_delivery']?>">
						<i class="fal fa-tenge form_icon"></i>
					</div>
					</div>

					<br>

					<? $red_pct = isset($cmp['red']) ? (int)$cmp['red'] : 10; // company.red: 0 = жасыру, 5 / 10 = пайыз ?>
					<? if ($red_pct > 0): ?>
					<div class="form_im form_imss tf_red">
						<!-- <div class="form_span">Тип оплаты:</div> -->
						<div class="form_im_slo " data-type-name="RED" data-nall="">
							<div class="form_im_slo_i form_im_slo_red btype_red " data-type="<?=$red_pct?>" data-init="<?=(!empty($cashbox_d['paid']) && (int)@$cashbox_d['pay_red'] > 0 && !in_array((int)@$cashbox_d['order_type'], [1, 2]) && (string)@$cashbox_d['payment_method'] != 'mixed') ? 1 : 0?>"><i class="far fa-percent pay_ic"></i>RED <?=$red_pct?>%</div>
						</div>
					</div>
					<? endif ?>
					<? if ($pr_list): // Акция: тағам сомасынан % жеңілдік ?>
					<div class="form_im form_imss sel_promo" data-val="<?=$pr_cur?>">
						<div class="form_span"><?=t::w('Promotion:', 'Акция:')?></div>
						<div class="form_im_slo "><div class="form_im_slo_i <?=(!$pr_cur ? 'form_im_slo_act' : '')?>" data-type="0" data-pct="0"><?=t::w('No promotion', 'Жоқ')?></div></div>
						<? foreach ($pr_list as $pr): ?>
							<div class="form_im_slo "><div class="form_im_slo_i <?=((int)$pr['id'] == $pr_cur ? 'form_im_slo_act' : '')?>" data-type="<?=(int)$pr['id']?>" data-pct="<?=promo::pct($pr['percent'])?>"><i class="far fa-tags pay_ic"></i><?=htmlspecialchars(promo::label($pr['name'], $pr['percent']))?></div></div>
						<? endforeach ?>
						<div class="promo_info dsp_n"></div>
					</div>
					<? endif ?>
					<? if ($lc_on): ?><div class="lc_box dsp_n" data-oid="<?=$cashbox_id?>"></div><? endif ?>

					<br><br>
					
					<div class="pay_box">
					<div class="pay_box_h"><?=t::w('Payment', 'Төлем')?></div>
					<? // Предоплата: дайын сомалар, «Толық» — жалпы сома, «+» — басқа сома
						$qr_list = [0, 1000, 2000, 3000, 5000, 10000];
						// pay_prepay — предоплата кез келген түрмен (аударым, QR, RED, аралас); ескі тапсырыстарда — pay_qr
						$qr_cur = (int)@$cashbox_d['pay_prepay'] > 0 ? (int)$cashbox_d['pay_prepay'] : (int)$cashbox_d['pay_qr'];
						// RED / аралас предоплатада pay_prepay-де RED үстемесі де бар: өрісте үстемесіз сома тұрады (үстемені JS қайта қосады)
						if ((int)@$cashbox_d['pay_prepay'] > 0 && in_array((string)@$cashbox_d['prepay_method'], ['red', 'mix'], true)) $qr_cur = max(0, $qr_cur - (int)@$cashbox_d['pay_red']);
						$qr_custom = !in_array($qr_cur, $qr_list);
					?>
					<div class="cashbox_pay_btype">
						<div class="form_im form_imss sel_qr">
							<div class="form_span"><?=t::w('Prepayment:', 'Алдын ала төлем (предоплата):')?></div>
							<? foreach ($qr_list as $qr): ?>
								<div class="form_im_slo ">
									<div class="form_im_slo_i <?=(!$qr_custom && $qr_cur == $qr ? 'form_im_slo_act' : '')?>" data-type="<?=$qr?>"><?=number_format($qr, 0, '', ' ')?> тг</div>
								</div>
							<? endforeach ?>
							<? // Тағам сомасы (жеткізусіз): мыс. тағам RED-пен, жеткізу басқа түрмен. Жеткізу 0 болса жасырылады ?>
							<div class="form_im_slo <?=((int)$cashbox_d['pay_delivery'] > 0 ? '' : 'dsp_n')?>">
								<div class="form_im_slo_i sel_qr_food <?=(!$qr_custom && (int)$cashbox_d['pay_delivery'] > 0 && $qr_cur == $total ? 'form_im_slo_act' : '')?>" data-type="food"><?=number_format($total, 0, '', ' ')?> тг</div>
							</div>
							<? // Кейтеринг (іс-шара күні + қонақ саны): жалпы соманың 50% предоплатасы (2026-12-08) ?>
							<? if (class_exists('bt', false) && bt::$type && bt_has('guests') && bt_has('prepay')): ?>
								<div class="form_im_slo ">
									<div class="form_im_slo_i sel_qr_half" data-type="half">50%&nbsp;·&nbsp;<span><?=number_format(round(($total + $cashbox_d['pay_delivery']) / 2), 0, '', ' ')?></span>&nbsp;тг</div>
								</div>
							<? endif ?>
							<div class="form_im_slo ">
								<div class="form_im_slo_i sel_qr_full" data-type="full"><?=number_format($total + $cashbox_d['pay_delivery'], 0, '', ' ')?> тг</div>
							</div>
							<div class="form_im_slo ">
								<div class="form_im_slo_i sel_qr_add <?=($qr_custom ? 'form_im_slo_act' : '')?>" data-type="add"><i class="fal fa-plus"></i>&nbsp; <?=t::w('Other', 'Басқа')?></div>
							</div>
						</div>
						<div class="form_im qr_inp <?=($qr_custom ? '' : 'dsp_n')?>">
							<input type="tel" class="form_txt fr_price btype_qr" placeholder="<?=t::w('Other amount', 'Басқа сома')?>" data-val="<?=$qr_cur?>" value="<?=$qr_cur?>">
							<i class="fal fa-tenge form_icon"></i>
						</div>
						<? $qrm_cur = (!empty($cashbox_d['paid']) && in_array((string)@$cashbox_d['prepay_method'], ['transfer','qr','cash','red','mix'])) ? $cashbox_d['prepay_method'] : 'qr'; ?>
						<? // Кейтеринг (2026-12-08): предоплата тек Kaspi арқылы (QR не аударым) — қолма-қол, RED, аралас жасырылады
						   $qr_kaspi = class_exists('bt', false) && bt::$type && bt_has('guests') && bt_has('prepay');
						   if ($qr_kaspi && !in_array($qrm_cur, ['qr','transfer'], true)) $qrm_cur = 'qr'; ?>
						<div class="form_im form_imss sel_qrm <?=($qr_cur > 0 ? '' : 'dsp_n')?>" data-val="<?=$qrm_cur?>">
							<div class="form_span"><?=t::w('Prepaid with:', 'Предоплата немен төленді:')?></div>
							<div class="form_im_slo "><div class="form_im_slo_i <?=($qrm_cur == 'transfer' ? 'form_im_slo_act' : '')?>" data-type="transfer"><i class="far fa-exchange-alt pay_ic"></i><?=($qr_kaspi ? 'Kaspi '.t::w('transfer', 'аударым') : t::w('Transfer', 'Аударым'))?></div></div>
							<div class="form_im_slo "><div class="form_im_slo_i <?=($qrm_cur == 'qr' ? 'form_im_slo_act' : '')?>" data-type="qr"><i class="far fa-qrcode pay_ic"></i>Kaspi QR</div></div>
							<? if (!$qr_kaspi): ?>
							<div class="form_im_slo "><div class="form_im_slo_i <?=($qrm_cur == 'cash' ? 'form_im_slo_act' : '')?>" data-type="cash"><i class="far fa-money-bill-wave pay_ic"></i><?=t::w('Cash', 'Қолма-қол')?></div></div>
							<? if (@$red_pct > 0): // company.red = 0 болса RED шықпайды ?>
							<div class="form_im_slo "><div class="form_im_slo_i <?=($qrm_cur == 'red' ? 'form_im_slo_act' : '')?>" data-type="red"><i class="far fa-percent pay_ic"></i>RED <?=$red_pct?>%</div></div>
							<? endif ?>
							<div class="form_im_slo "><div class="form_im_slo_i sel_pay_mix2" data-type="mix"><i class="far fa-random pay_ic"></i><?=t::w('Mixed', 'Аралас')?></div></div>
							<? endif ?>
						</div>
						<? // Аралас төлем (предоплата да, Кафе де бірдей): үстінде «Бөлінді / Қалды» жолағы, әр түр бір жолда,
						   // «← Қалғаны» батырмасы қалған соманы сол жолға жазады, RED жолында +% үстеме, астында «Клиент төлейді» қорытындысы
						$mix_rows = (@$red_pct > 0 ? ['red' => ['RED '.$red_pct.'%', 'fa-percent']] : []) + [
							'cash' => [t::w('Cash', 'Қолма-қол'), 'fa-money-bill-wave'],
							'qr' => ['Kaspi QR', 'fa-qrcode'],
							'transfer' => [t::w('Transfer', 'Аударым'), 'fa-exchange-alt'],
						];
						$mix_box = function ($cls) use ($mix_rows) { ?>
							<div class="mixp">
								<div class="mixp_t"><span><?=t::w('Split', 'Бөлінді')?> <b class="mixp_s">0</b> / <span class="mixp_n">0</span> тг</span><span class="mixp_r"></span></div>
								<div class="mixp_bar"><i></i></div>
							</div>
							<? foreach ($mix_rows as $mk => $mr): ?>
								<div class="form_im pay_mix_i mix_row" data-k="<?=$mk?>">
									<span class="mix_ic"><i class="far <?=$mr[1]?>"></i></span>
									<span class="mix_nm"><?=$mr[0]?><? if ($mk == 'red'): ?><small class="mix_sur"></small><? endif ?></span>
									<input type="tel" class="form_txt fr_price <?=$cls?>" data-name="<?=$mk?>" placeholder="0 тг" data-val="0">
									<div class="mix_fill"><i class="far fa-arrow-left"></i> <?=t::w('Rest', 'Қалғаны')?> <b></b></div>
								</div>
							<? endforeach ?>
							<div class="mix_total dsp_n"><span><?=t::w('Client pays', 'Клиент төлейді')?></span><b></b></div>
						<? }; ?>
						<div class="mix_red_info qrm_red_info dsp_n"></div>
						<div class="qrm_mix mix_box dsp_n">
							<? $mix_box('btype_qrmix') ?>
						</div>
					</div>
					
					<div class="cashbox_pay_bsem">
						<div class="form_im">
							<div class="form_span"><?=t::w('Remaining:', 'Қалған сома:')?></div>
							<div class="cashbox_pay_bsemc btype_cash fr_price" data-val="<?=$total + $cashbox_d['pay_delivery'] - $qr_cur?>"><?=$total + $cashbox_d['pay_delivery'] - $qr_cur?></div>
						</div>
						<!-- <div class="form_im">
							<div class="form_span"><?=t::w('Total:', 'Қорытынды:')?></div>
							<div class="cashbox_pay_bsemc cashbox_pay_bsemt fr_price"><?=$total?></div>
						</div> -->
					</div>

					<? // Кафе: төлем түрі (бір түр немесе аралас)
						// кілт = retail_orders.payment_method мәні, сома сол бағанға жазылады (transfer → pay_transfer, qr → pay_qr, cash → pay_cash)
						$pay_list = ['transfer' => t::w('Transfer', 'Аударым'), 'qr' => 'Kaspi QR', /* 'halyk' => 'Halyk QR', 'card' => 'Картамен', */ 'cash' => t::w('Cash', 'Қолма-қол')]; // Halyk QR, Картамен уақытша жасырылды
					?>
					<? $pay_ic = ['transfer' => 'fa-exchange-alt', 'qr' => 'fa-qrcode', 'cash' => 'fa-money-bill-wave']; // төлем түрлерінің иконкалары ?>
					<div class="tf_paytype dsp_n">
						<? $pay_edit = !empty($cashbox_d['paid']) ? (string)@$cashbox_d['payment_method'] : ''; if ($pay_edit == 'mixed') $pay_edit = 'mix'; ?>
						<div class="form_im form_imss sel_pay" data-val="" data-edit="<?=htmlspecialchars($pay_edit)?>">
							<div class="form_span"><?=t::w('Payment type:', 'Төлем түрі:')?></div>
							<? foreach ($pay_list as $pay_key => $pay): ?>
								<div class="form_im_slo ">
									<div class="form_im_slo_i" data-type="<?=$pay_key?>"><? if (!empty($pay_ic[$pay_key])): ?><i class="far <?=$pay_ic[$pay_key]?> pay_ic"></i><? endif ?><?=$pay?></div>
								</div>
							<? endforeach ?>
							<div class="form_im_slo ">
								<div class="form_im_slo_i sel_pay_mix" data-type="mix"><i class="far fa-random pay_ic"></i><?=t::w('Mixed', 'Аралас')?></div>
							</div>
							<div class="form_im_slo ">
								<div class="form_im_slo_i" data-type="unpaid"><i class="far fa-clock pay_ic"></i><?=t::w('Unpaid', 'Төленбеген')?></div>
							</div>
						</div>
						<div class="pay_cash dsp_n">
							<div class="form_im form_imss sel_given">
								<div class="form_span"><?=t::w('Customer gave:', 'Клиент берді:')?></div>
								<? foreach ([1000, 2000, 5000, 10000, 20000] as $bill): ?>
									<div class="form_im_slo ">
										<div class="form_im_slo_i" data-type="<?=$bill?>"><?=number_format($bill, 0, '', ' ')?> тг</div>
									</div>
								<? endforeach ?>
							</div>
							<div class="form_im">
								<input type="tel" class="form_txt fr_price btype_given" placeholder="<?=t::w('Other amount', 'Басқа сома')?>" data-val="0">
								<i class="fal fa-tenge form_icon"></i>
							</div>
							<div class="pay_change"><span><?=t::w('Change:', 'Сдача (қайтарым):')?></span> <b class="pay_change_c">0 тг</b></div>
						</div>
						<div class="pay_mix mix_box dsp_n">
							<? // Аралас төлемде RED те болады: RED бөлігіне RED % үстеме қосылады (pay_red), RED ақшасы pay_qr-ға жазылады
							$mix_box('btype_mix') ?>
						</div>
					</div>

					</div>
				</div>
					<? // Ресторан сервис % (2026-12-08): тек «Залда» (4) тапсырысына, company.service_pct. JS тағам сомасына қосып, жалпыға қосады
						$svc_pct = (int)@$cmp['service_pct']; ?>
					<? if ($svc_pct > 0): ?>
						<? $svc_on = !(!empty($cashbox_d['paid']) && (int)@$cashbox_d['order_type'] == 4 && isset($cashbox_d['pay_service']) && !(int)$cashbox_d['pay_service']); // өзгертуде: бұрын өшірілген болса өшік ?>
						<label class="tf_svc dsp_n<?=($svc_on ? '' : ' tf_svc_off')?>" data-pct="<?=$svc_pct?>" data-base="<?=$total?>" data-val="0" title="<?=t::w('Service charge', 'Сервис ақысы')?>">
							<i class="far fa-concierge-bell tf_svc_ico"></i>
							<span class="tf_svc_t"><b><?=t::w('Service', 'Сервис')?> <?=$svc_pct?>%</b><small><?=t::w('Dine-in orders only', 'Тек залдағы тапсырыс')?></small></span>
							<b class="tf_svc_v">0 тг</b>
							<input type="checkbox" class="tf_svc_on"<?=($svc_on ? ' checked' : '')?>><i class="tf_svc_sw"></i>
						</label>
					<? endif ?>
					<div class="pay_foot">
					<div class="cashbox_pay_btotol">
						<div class="form_span"><?=t::w('Grand total:', 'Жалпы ақшасы:')?></div>
						<div class="cashbox_pay_btotol_c fr_price" data-val="<?=$total + $cashbox_d['pay_delivery']?>" data-on-val="<?=$total?>"><?=$total + $cashbox_d['pay_delivery']?></div>
					</div>

					<div class="form_im">
						<? if (@$_GET['id']): ?>
							<div class="btn btn_cl cashbox_pay2" data-id="<?=$cashbox_id?>" data-type="ubd"><i class="far fa-check"></i><span><?=t::w('Edit', 'Өзгерту')?></span></div>
							<? if ($cmp['print'] == 1): ?>
								<div class="btn cashbox_pay2" data-id="<?=$cashbox_id?>" data-type="ubd" data-print="1" data-kinds="<?=$rc_kinds?>"><i class="far fa-check-double"></i><span><?=t::w('Sell and print', 'Сату және чек шығару')?></span></div>
							<? endif ?>
						<? else: ?>
							<div class="btn cashbox_pay2" data-id="<?=$cashbox_id?>" data-type="check" data-print="<?=$cmp['print']?>" data-kinds="<?=$rc_kinds?>"><i class="far fa-check-double"></i><span><?=t::w('Save and print', 'Сақтау және чек шығару')?></span></div>
						<? endif ?>
					</div>
					</div>
				</div>

			</div>
		</div>
	</div>


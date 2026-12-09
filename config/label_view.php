<?
// «Жапсырма басу» бетінің көрінісі (2026-12-09): 1) тауар таңдау, 2) жапсырма баптауы, 3) үлкен көрініс пен басу.
// Админдегі products/labels.php мен кассадағы labels/index.php осы файлды include етеді — екі жерде бет бірдей.
// Бұл файл adm.duken.c/config мен pos.duken.c/config ішінде БІРДЕЙ болуы керек. config/label.php (lbl) керек.
// Керек айнымалылар: $rows, $o, $cands, $add, $note, $total, $cname, $test және
// $LV = ['action' => форма мекенжайы, 'opt' => көтерме баға бар ма, 'doc' => құжат id не 0, 'no_code' => [id..],
//        'gen' => штрихкод жасайтын мекенжай не '', 'csrf' => оның токені, 'nm' => function ($p) тауар атауы];
$lv_h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$lv_t = $o['t']; $lv_a4 = $lv_t === 'a4';
list($lv_W, $lv_H) = lbl::dims($lv_t);
$lv_ok = $total && $total <= lbl::MAX;
$lv_real = array_values(array_filter($rows, function ($r) { return $r['id'] > 0; })); // тест жапсырма тізімде көрінбейді
$lv_chk = function ($k, $lbl) use ($o) { return '<label class="lv_chk"><input type="checkbox" name="f_'.$k.'" value="1" '.($o[$k] ? 'checked' : '').'><span>'.$lbl.'</span></label>'; };
?>
<style>
.lv{display:grid;grid-template-columns:minmax(0,1fr) 440px;gap:16px;align-items:start;margin-top:20px;color:#1c1f1d}
.lv_side{display:flex;flex-direction:column;gap:12px;position:sticky;top:16px}
.lv_card{background:#fff;border:1px solid #e6e8e4;border-radius:16px;padding:16px}
.lv_card h2{display:flex;align-items:center;gap:10px;margin:0 0 12px;font-size:17px;font-weight:700;line-height:1.2}
.lv_num{flex:none;width:26px;height:26px;border-radius:50%;background:#e7f5ee;color:#08794b;font-size:14px;font-weight:700;display:inline-flex;align-items:center;justify-content:center}
.lv_find{display:flex;gap:8px}
.lv_find_i{position:relative;flex:1;min-width:0}
.lv_find_i i{position:absolute;left:16px;top:50%;transform:translateY(-50%);color:#9aa19b;font-size:18px;pointer-events:none}
.lv_find_i input{width:100%;height:56px;box-sizing:border-box;border:1.5px solid #d6dbd8;border-radius:14px;padding:0 14px 0 46px;font:inherit;font-size:17px;background:#fff;color:inherit}
.lv_find_i input:focus{outline:0;border-color:#0c8f59;box-shadow:0 0 0 3px #e7f5ee}
.lv_btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 18px;border:1px solid #d6dbd8;border-radius:12px;background:#fff;color:#1c1f1d;font:inherit;font-weight:600;cursor:pointer;text-decoration:none;white-space:nowrap}
.lv_btn:hover{border-color:#0c8f59;color:#0c8f59}
.lv_find .lv_btn{height:56px;border-radius:14px}
.lv_cands{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.lv_cands_h{width:100%;font-size:13px;color:#6b716d}
.lv_msg{font-size:14px;margin-top:12px;line-height:1.4}.lv_red{color:#b42318}.lv_warn{color:#8a5a00}
.lv_list{margin-top:14px}
.lv_row{display:flex;align-items:center;gap:12px;padding:10px 8px;border-top:1px solid #eef0ed;border-radius:10px;cursor:pointer}
.lv_row.on{background:#f3faf6}
.lv_nm{flex:1;min-width:0}
.lv_nm b{display:block;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lv_nm span{font-size:13px;color:#6b716d;font-variant-numeric:tabular-nums}
.lv_old{width:104px;height:48px;box-sizing:border-box;border:1px solid #d6dbd8;border-radius:12px;padding:0 10px;font:inherit;text-align:right;background:#fff}
.lv_q{flex:none;display:inline-flex;align-items:center;border:1px solid #d6dbd8;border-radius:12px;overflow:hidden;background:#fff}
.lv_q button{width:48px;height:48px;border:0;background:#f6f7f5;color:#1c1f1d;font-size:22px;line-height:1;cursor:pointer}
.lv_q button:hover{background:#e7f5ee}
.lv_q input{width:58px;height:48px;border:0;text-align:center;font:inherit;font-size:17px;font-weight:700;background:#fff;color:inherit;-moz-appearance:textfield;padding:0}
.lv_q input::-webkit-outer-spin-button,.lv_q input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
.lv_x{flex:none;width:44px;height:48px;border:0;border-radius:10px;background:none;color:#9aa19b;font-size:18px;cursor:pointer}
.lv_x:hover{color:#c62828;background:#fdf0ee}
.lv_empty{margin-top:14px;padding:34px 16px;border:1.5px dashed #d6dbd8;border-radius:14px;text-align:center;color:#6b716d;font-size:15px;line-height:1.5}
.lv_empty i{display:block;font-size:30px;color:#b9c0ba;margin-bottom:8px}
.lv_lbl{font-size:13px;color:#6b716d;margin:0 0 6px}
.lv_seg{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-bottom:12px}
.lv_seg button{min-height:42px;border:1px solid #e6e8e4;border-radius:10px;background:#fff;color:#545a56;font:inherit;font-weight:600;cursor:pointer;font-variant-numeric:tabular-nums}
.lv_seg button.on{background:#e7f5ee;border-color:#bfe5d2;color:#08794b}
.lv_chks{display:flex;flex-wrap:wrap;gap:6px}
.lv_chk{position:relative;cursor:pointer;user-select:none}
.lv_chk input{position:absolute;opacity:0;pointer-events:none}
.lv_chk span{display:inline-flex;align-items:center;gap:6px;min-height:38px;padding:0 12px;border:1px solid #e6e8e4;border-radius:999px;background:#fff;color:#545a56;font-size:14px;font-weight:600;white-space:nowrap}
.lv_chk input:checked + span{background:#e7f5ee;border-color:#bfe5d2;color:#08794b}
.lv_chk input:checked + span::before{content:"✓";font-weight:800}
.lv_chk input:focus-visible + span,.lv button:focus-visible,.lv a:focus-visible{outline:2px solid #0ea768;outline-offset:1px}
.lv_stage{display:flex;align-items:center;justify-content:center;min-height:204px;padding:12px;background:#f1f3f0;border-radius:14px;overflow:hidden}
.lv_stage .lb_one{display:none;box-shadow:0 6px 18px rgba(0,0,0,.14)}
.lv_stage .lb_one.on{display:block}
.lv_stage .lb_one .lb_l{border:0}
.lv_stage_e{color:#6b716d;font-size:14px;text-align:center;line-height:1.5}
.lv_meta{display:flex;justify-content:space-between;gap:10px;margin:8px 2px 10px;font-size:14px;color:#6b716d}
.lv_meta b{color:#1c1f1d;font-variant-numeric:tabular-nums}
.lv_go{width:100%;min-height:52px;border:0;border-radius:14px;background:#0c8f59;color:#fff;font:inherit;font-size:17px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px}
.lv_go:hover{background:#0a7c4d}.lv_go:disabled{opacity:.45;pointer-events:none}
.lv_hint{font-size:13px;color:#6b716d;line-height:1.5;margin-top:12px}
.lv_hint a{color:#0c8f59;font-weight:600;text-decoration:none;white-space:nowrap}
@media (max-width:1100px){.lv{grid-template-columns:minmax(0,1fr)}.lv_side{position:static}}
@media (max-width:560px){.lv_row{flex-wrap:wrap}.lv_nm{flex-basis:100%}.lv_q{margin-left:auto}.lv_find .lv_btn span{display:none}}
<?=lbl::css($lv_t)?>
</style>

<form class="lv" method="post" action="<?=$lv_h($LV['action'])?>">
	<input type="hidden" name="set" value="1">
	<input type="hidden" name="t" value="<?=$lv_h($lv_t)?>">
	<input type="hidden" name="ids" value="<?=$lv_h(implode(',', array_column($lv_real, 'id')))?>">
	<? if (!empty($LV['doc'])): ?><input type="hidden" name="doc" value="<?=(int)$LV['doc']?>"><? endif ?>

	<section class="lv_card" aria-labelledby="lv_h1">
		<h2 id="lv_h1"><span class="lv_num">1</span><?=t::w('lb:Pick products', 'Тауар таңдау')?></h2>
		<div class="lv_find">
			<div class="lv_find_i"><i class="fal fa-search"></i><input type="search" name="add" value="<?=$lv_h($cands ? $add : '')?>" placeholder="<?=$lv_h(t::w('lb:find_ph', 'Атауы, артикул не штрихкод (сканерлеуге болады)'))?>" autocomplete="off" aria-label="<?=$lv_h(t::w('lb:Add product', 'Тауар қосу'))?>" autofocus></div>
			<button type="submit" class="lv_btn"><i class="fal fa-plus"></i><span><?=t::w('lb:Add', 'Қосу')?></span></button>
		</div>
		<? if ($cands): ?><div class="lv_cands"><div class="lv_cands_h"><?=t::w('lb:several', 'Бірнеше тауар табылды, керегін басыңыз:')?></div>
			<? foreach ($cands as $p): ?><button type="submit" name="pick" value="<?=(int)$p['id']?>" class="lv_btn"><?=$lv_h($LV['nm']($p))?> · <?=lbl::money($p['price'])?> ₸</button><? endforeach ?>
			<button type="submit" name="pick_all" value="<?=$lv_h(implode(',', array_column($cands, 'id')))?>" class="lv_btn" style="border-color:#0c8f59;color:#0c8f59"><i class="fal fa-check-double"></i> <?=t::w('lb:Add all', 'Бәрін қосу')?> (<?=count($cands)?>)</button></div><? endif ?>
		<? if ($note !== ''): ?><div class="lv_msg lv_red" role="alert"><?=$lv_h($note)?></div><? endif ?>

		<? if ($lv_real): ?>
		<div class="lv_list">
			<? foreach ($lv_real as $i => $r): ?>
			<div class="lv_row<?=($i === 0 ? ' on' : '')?>" data-i="<?=$i?>">
				<div class="lv_nm"><b><?=$lv_h($r['name'])?></b><span><?=lbl::money($r['price'])?> ₸<?=($r['kg'] ? '/'.$lv_h($r['ul']) : '')?> · <?=($r['code'] !== '' ? $lv_h($r['code']) : t::w('lb:no barcode', 'штрихкод жоқ'))?></span></div>
				<? if ($o['old']): ?><input class="lv_old" type="text" inputmode="numeric" name="o[<?=$r['id']?>]" value="<?=($r['old'] ?: '')?>" placeholder="<?=$lv_h(t::w('lb:Old price', 'Ескі баға'))?>" aria-label="<?=$lv_h(t::w('lb:Old price', 'Ескі баға'))?>"><? endif ?>
				<div class="lv_q"><button type="button" data-d="-1" aria-label="<?=$lv_h(t::w('lb:Less', 'Азайту'))?>">−</button><input type="number" name="n[<?=$r['id']?>]" min="0" max="500" value="<?=$r['n']?>" inputmode="numeric" aria-label="<?=$lv_h(t::w('Qty', 'Саны'))?>"><button type="button" data-d="1" aria-label="<?=$lv_h(t::w('lb:More', 'Көбейту'))?>">+</button></div>
				<button type="submit" name="del" value="<?=$r['id']?>" class="lv_x" title="<?=$lv_h(t::w('lb:Remove', 'Тізімнен алып тастау'))?>" aria-label="<?=$lv_h(t::w('lb:Remove', 'Тізімнен алып тастау'))?>"><i class="fal fa-times"></i></button>
			</div>
			<? endforeach ?>
		</div>
		<? else: ?><div class="lv_empty"><i class="fal fa-barcode-read"></i><?=t::w('lb:empty2', 'Тауар әлі таңдалмаған. Атауын жазыңыз не штрихкодын сканерлеңіз, тауар осы жерге қосылады.')?></div><? endif ?>
	</section>

	<aside class="lv_side">
		<section class="lv_card" aria-labelledby="lv_h2">
			<h2 id="lv_h2"><span class="lv_num">2</span><?=t::w('lb:Label', 'Жапсырма')?></h2>
			<div class="lv_lbl"><?=t::w('Label size', 'Жапсырма өлшемі')?>, <?=t::w('mm', 'мм')?></div>
			<div class="lv_seg" role="group" aria-label="<?=$lv_h(t::w('Label size', 'Жапсырма өлшемі'))?>">
				<? foreach (lbl::SIZES as $k => $s): ?><button type="submit" name="t" value="<?=$k?>" class="<?=($lv_t === $k ? 'on' : '')?>"><?=$s[0]?>×<?=$s[1]?></button><? endforeach ?>
				<button type="submit" name="t" value="a4" class="<?=($lv_a4 ? 'on' : '')?>" title="<?=$lv_h(t::w('lb:a4_t', 'A4 парақ, бір бетте 3×8 ценник'))?>">A4 · 3×8</button>
			</div>
			<div class="lv_lbl"><?=t::w('lb:Shown', 'Жапсырмада көрінеді')?></div>
			<div class="lv_chks">
				<?=$lv_chk('shop', t::w('lb:Shop name', 'Дүкен атауы'))?><?=$lv_chk('bc', t::w('lb:Barcode', 'Штрихкод'))?><?=$lv_chk('art', t::w('lb:Article', 'Артикул'))?><?=$lv_chk('date', t::w('lb:Date', 'Күні'))?><?=$lv_chk('old', t::w('lb:Old price', 'Ескі баға'))?><?=(!empty($LV['opt']) ? $lv_chk('opt', t::w('lb:Opt price', 'Көтерме бағасы')) : '')?>
			</div>
		</section>

		<section class="lv_card" aria-labelledby="lv_h3">
			<h2 id="lv_h3"><span class="lv_num">3</span><?=t::w('lb:Preview and print', 'Көрініс және басу')?></h2>
			<div class="lv_stage">
				<? if ($lv_ok): foreach ($rows as $i => $r) echo lbl::one($r, $o, $cname, 300, 180, ' data-i="'.$i.'"'.($i === 0 ? ' data-on="1"' : ''));
				else: ?><div class="lv_stage_e"><?=($total > lbl::MAX ? t::w('lb:too_many', 'Бір рет 2000 жапсырмаға дейін басылады, санын азайтыңыз.') : t::w('lb:stage_e', 'Тауар қосқанда жапсырма осы жерде көрінеді'))?></div><? endif ?>
			</div>
			<div class="lv_meta"><span><b><?=$total?></b> <?=t::w('lb:labels', 'жапсырма')?></span><span><?=($lv_a4 ? 'A4, 3×8' : $lv_W.'×'.$lv_H.' '.t::w('mm', 'мм'))?></span></div>
			<button type="button" class="lv_go" <?=($lv_ok ? '' : 'disabled')?>><i class="fal fa-print"></i> <?=t::w('lb:Print', 'Басып шығару')?></button>
			<? if (!empty($LV['no_code']) && $o['bc']): ?><div class="lv_msg lv_warn"><?=count($LV['no_code'])?> <?=t::w('lb:no_code2', 'тауарда штрихкод жоқ, жапсырмада сызықсыз шығады.')?>
				<? if (!empty($LV['gen'])): ?> <button type="button" class="lv_btn lv_gen" style="margin-top:8px" data-url="<?=$lv_h($LV['gen'])?>" data-csrf="<?=$lv_h($LV['csrf'])?>" data-ids="<?=$lv_h(json_encode(array_values($LV['no_code'])))?>"><i class="fal fa-barcode"></i> <?=t::w('Generate barcode', 'Штрихкод жасау')?></button><? endif ?></div><? endif ?>
			<div class="lv_hint"><?=t::w('lb:hint3', 'Басу терезесінде жапсырма принтерін таңдаңыз. Қағаз өлшемі')?> <?=($lv_a4 ? 'A4' : $lv_W.'×'.$lv_H.' '.t::w('mm', 'мм'))?>, <?=t::w('lb:hint4', 'жиектер жоқ, масштаб 100%.')?>
				<? if (!$lv_real): ?><a href="<?=$lv_h($LV['action'])?>?test=1"><?=t::w('lb:Test label', 'Тест жапсырма')?> →</a><? endif ?></div>
		</section>
	</aside>
</form>
<? if ($lv_ok) echo lbl::sheet($rows, $o, $cname, 'lb_off'); ?>

<script>
(function () {
	var f = document.querySelector('.lv'), tm;
	var keep = function () { try { sessionStorage.lv_y = window.scrollY } catch (e) {} };
	var send = function () { keep(); f.submit() };
	f.addEventListener('change', function (e) { if (e.target.name !== 'add') send() });
	f.addEventListener('submit', keep);
	try { if (sessionStorage.lv_y) { window.scrollTo(0, +sessionStorage.lv_y); sessionStorage.removeItem('lv_y') } } catch (e) {}
	// Enter (сканер де Enter жібереді) тауар қосады
	f.elements.add.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); send() } });
	f.querySelectorAll('.lv_old').forEach(function (i) { i.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '') }) });
	// − / + : санын өзгертеді, сәл күтіп бетті жаңартады (қатарынан бірнеше рет басуға болады)
	var show = function (i) {
		f.querySelectorAll('.lv_row').forEach(function (r) { r.classList.toggle('on', r.dataset.i === String(i)) });
		f.querySelectorAll('.lv_stage .lb_one').forEach(function (l) { l.classList.toggle('on', l.dataset.i === String(i)) });
		try { sessionStorage.lv_i = i } catch (e) {}
	};
	f.addEventListener('click', function (e) {
		var b = e.target.closest('.lv_q button'), row = e.target.closest('.lv_row');
		if (b) { var inp = b.parentNode.querySelector('input'); inp.value = Math.max(0, Math.min(500, (parseInt(inp.value, 10) || 0) + +b.dataset.d)); clearTimeout(tm); tm = setTimeout(send, 450) }
		if (row && !e.target.closest('.lv_x')) show(row.dataset.i);
	});
	// таңдалған жолдың жапсырмасы үлкен көріністе (бет жаңарғанда да сақталады)
	var cur = 0; try { cur = +sessionStorage.lv_i || 0 } catch (e) {}
	if (!f.querySelector('.lv_stage .lb_one[data-i="' + cur + '"]')) cur = 0;
	show(cur);
	// Штрихкоды жоқтарға ішкі EAN-13 жасау, сосын бет жаңарады
	var g = f.querySelector('.lv_gen');
	if (g) g.addEventListener('click', function () {
		var go = function () {
			var fd = new FormData(); fd.append('csrf', g.dataset.csrf); fd.append('ids', g.dataset.ids); g.disabled = true;
			fetch(g.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (d) {
				if (!d.ok) { g.disabled = false; (window.mess || alert)(d.msg || <?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>, 'err'); return }
				send();
			}).catch(function () { g.disabled = false; (window.mess || alert)(<?=json_encode(t::w('net_err', 'Байланыс қатесі, қайта көріңіз'), JSON_UNESCAPED_UNICODE)?>, 'err') });
		};
		if (window.ask) ask(<?=json_encode(t::w('lb:Generate EAN-13 confirm', 'Штрихкоды жоқ тауарларға ішкі EAN-13 (2…) жасаймыз ба?'), JSON_UNESCAPED_UNICODE)?>, go, { ok: <?=json_encode(t::w('lb:Generate', 'Жасау'), JSON_UNESCAPED_UNICODE)?> }); else go();
	});
	<?=lbl::print_js('.lv_go', !empty($test))?>
})();
</script>

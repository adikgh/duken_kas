<? // Смена ашу формасы: shift/index.php мен кассадағы «Сменаны ашу» терезесінде ортақ. Керек: lib.php, $sh_def (әдепкі бастапқы ақша)
	if (!isset($sh_def)) $sh_def = shl::default_open($company, $branch);
?>
<div class="sh_open" data-csrf="<?=shl::h(shl::csrf())?>">
	<div class="form_im">
		<div class="form_span"><?=t::w('Opening cash', 'Бастапқы ақша (кассадағы қолма-қол)')?></div>
		<input type="text" inputmode="numeric" autocomplete="off" class="form_txt sh_open_amt" value="<?=(int)$sh_def?>">
		<i class="fal fa-coins form_icon"></i>
	</div>
	<div class="sh_note"><?=t::w('Opening cash note', 'Әдепкі — соңғы смена жабылғанда кассада қалған сома. Қажет болса өзгертіңіз.')?></div>
	<div class="btn sh_open_btn"><i class="far fa-check"></i><span><?=t::w('Open shift', 'Сменаны ашу')?></span></div>
</div>
<script>
	document.addEventListener('click', function (e) {
		var b = e.target.closest('.sh_open_btn'); if (!b || b.classList.contains('sh_busy')) return
		var box = b.closest('.sh_open'), f = new FormData()
		f.append('csrf', box.getAttribute('data-csrf')); f.append('amount', box.querySelector('.sh_open_amt').value)
		b.classList.add('sh_busy')
		fetch('/shift/get.php?open', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
			if (j.ok) location.reload()
			else { b.classList.remove('sh_busy'); (window.mess || alert)(j.msg || <?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>) }
		}).catch(function () { b.classList.remove('sh_busy'); (window.mess || alert)(<?=json_encode(t::w('Error', 'Қате шықты'), JSON_UNESCAPED_UNICODE)?>) })
	})
</script>

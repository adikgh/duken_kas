<? // Кассада смена ашық емес болса: «Сменаны ашу» терезесі. Төлем кезінде сервер 'noshift' қайтарса да осы терезе шығады.
	if (shl::ok()):
		$ov_cur = shl::cur($company, $branch, $user_id);
?>
<div class="sh_ov<?=($ov_cur ? ' dsp_n' : '')?>" id="sh_ov">
	<div class="sh_ov_c">
		<h4><i class="fal fa-cash-register"></i> <?=t::w('Shift is closed', 'Смена ашылмаған')?></h4>
		<p><?=t::w('Open shift to sell', 'Сату үшін алдымен сменаны ашыңыз.')?></p>
		<? include __DIR__.'/open_form.php'; ?>
		<a class="sh_ov_skip" href="javascript:;" onclick="document.getElementById('sh_ov').classList.add('dsp_n')"><?=t::w('Later', 'Кейін')?></a>
	</div>
</div>
<? endif ?>

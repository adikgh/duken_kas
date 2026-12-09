<? include "../config/core.php";

	// Тест чек (2026-12-09): чек принтерінің қағаз енін тексеру. ?w=58 не 80. Базаға ештеңе жазылмайды.
	// Бұл файл pos.duken.c/printers мен adm.duken.c/printers ішінде БІРДЕЙ.
	if (!$user_id || !$company) { header('location: /'); exit(); }
	$w = (int)@$_GET['w'] == 58 ? 58 : 80;
	$pw = $w == 58 ? 48 : 72; // басылатын ені, мм
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
	$cn = mysqli_fetch_row(db::query("select name from company where id = '".(int)$company."'"));
	$cname = trim(strip_tags((string)@$cn[0])) ?: 'Berik Duken';
	$rows = [['Нан', '1 шт', 200], ['Сүт 1 л', '2 шт', 1100], ['Алма', '0.750 кг', 675]];
	$sum = array_sum(array_column($rows, 2));
?><!DOCTYPE html>
<html lang="kk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Тест чек <?=$w?> мм</title>
<link rel="icon" href="data:,">
<style>
	@page { size: <?=$w?>mm auto; margin: 0 }
	html, body { margin: 0; padding: 0; background: #fff; color: #000 }
	body { font: <?=($w == 58 ? 11 : 13)?>px/1.35 Arial, Helvetica, sans-serif }
	.r { width: <?=$pw?>mm; padding: 2mm 0 10mm; margin: 0 auto }
	h1 { font-size: 1.5em; text-align: center; margin: 0 0 1mm }
	.c { text-align: center } .b { font-weight: 700 }
	hr { border: 0; border-top: 1px dashed #000; margin: 1.5mm 0 }
	table { width: 100%; border-collapse: collapse } td { padding: .4mm 0; vertical-align: top } td:last-child { text-align: right; white-space: nowrap }
	.t td { font-size: 1.25em; font-weight: 700 }
	.ruler { display: flex; justify-content: space-between; font-size: .8em; border-bottom: 1px solid #000; margin-top: 1mm }
	.note { font-size: .9em; margin-top: 1.5mm }
	@media screen { body { background: #f1f3f0; padding: 16px 0 } .r { background: #fff; padding: 4mm; box-shadow: 0 2px 10px rgba(0,0,0,.12) } }
</style>
</head>
<body>
<div class="r">
	<h1><?=$h($cname)?></h1>
	<div class="c b">ТЕСТ ЧЕК · <?=$w?> мм</div>
	<div class="c"><?=date('d.m.Y H:i')?></div>
	<hr>
	<table>
		<? foreach ($rows as $r): ?><tr><td><?=$h($r[0])?><br><?=$h($r[1])?></td><td><?=number_format($r[2], 0, '', ' ')?> ₸</td></tr><? endforeach ?>
	</table>
	<hr>
	<table class="t"><tr><td>ЖАЛПЫ</td><td><?=number_format($sum, 0, '', ' ')?> ₸</td></tr></table>
	<hr>
	<div class="ruler"><span>◀</span><span><?=$pw?> мм</span><span>▶</span></div>
	<div class="note">Екі жақтағы ◀ ▶ белгісі де толық көрінсе, қағаз ені дұрыс. Бір жағы кесілсе, «Принтерлер» бетінде басқа енді таңдаңыз не басу терезесінде «Жиектер: жоқ», «Масштаб: 100%» етіңіз.</div>
	<div class="c" style="margin-top:2mm">Berik Duken</div>
</div>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print() }, 300) })</script>
</body>
</html>

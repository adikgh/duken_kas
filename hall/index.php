<? include "../config/core.php";

	// Зал схемасы (2026-12-08, iiko үлгісімен): үстелдер торы, түсі — күйі. Бос үстелді басса жаңа тапсырыс сол үстелге ашылады,
	// бос емесін басса — тапсырыс парағы: тағам қосу, пречек, үстел ауыстыру, төлеу және жабу. Деректер hall/get.php?list (10 с сайын).
	if (!$user_id) { header('location: /'); exit(); }
	require_once "../config/tables.php";
	if (!tbl::on($company)) { header('location: /cashbox/'); exit(); }

	$menu_name = 'hall';
	$css = ['hall'];
	$js = ['hall'];
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$W = [
		'free' => t::w('hl:Free', 'Бос'), 'open' => t::w('hl:Open', 'Тапсырыс ашық'), 'ready' => t::w('hl:Ready', 'Тағам дайын'),
		'served' => t::w('hl:Served', 'Столда'), 'bill' => t::w('hl:Bill', 'Пречек берілді'), 'unpaid' => t::w('Unpaid', 'Төленбеген'),
		'min' => t::w('hl:min', 'мин'), 'seats' => t::w('hl:seats', 'орын'), 'add' => t::w('hl:Add dishes', 'Тағам қосу'),
		'pre' => t::w('hl:Precheck', 'Пречек'), 'move' => t::w('hl:Move', 'Үстел ауыстыру'), 'pay' => t::w('hl:Pay close', 'Төлеу және жабу'),
		'close' => t::w('hl:Close', 'Жабу (үстелді босату)'), 'how' => t::w('How did they pay?', 'Немен төледі?'), 'cash' => t::w('Cash', 'Қолма-қол'),
		'transfer' => t::w('Transfer', 'Аударым'), 'pick' => t::w('hl:Pick free', 'Бос үстелді таңдаңыз'), 'back' => t::w('Back', 'Артқа'),
		'all' => t::w('hl:All', 'Барлығы'), 'total' => t::w('hl:Total', 'Жиыны'), 'done' => t::w('hl:Closed', 'Тапсырыс жабылды'),
		'err' => t::w('hl:Error', 'Қате шықты'), 'mixed' => t::w('hl:Mixed hint', 'Аралас төлем — «Тапсырыстар» бетінде'),
		'st1' => t::w('st:Жаңа', 'Жаңа'), 'st8' => t::w('st:Дайындалуда', 'Дайындалуда'), 'st2' => t::w('st:Дайын', 'Дайын'), 'st9' => t::w('st:Столда', 'Столда'),
		'svc' => t::w('Service', 'Сервис'), 'empty' => tbl::w('tb:Empty'), 'busy' => tbl::w('tb:Busy'),
	];
?>
<? include "../block/header.php"; ?>

	<div class="bl_c">
		<div class="head_c or_head"><h1><?=t::w('hl:Hall', 'Зал')?></h1></div>
	</div>
	<div class="bl_c">
	<div class="hall" data-w="<?=$h(json_encode($W, JSON_UNESCAPED_UNICODE))?>">
		<div class="hall_top">
			<div class="hall_zones" role="tablist"></div>
			<div class="hall_legend">
				<span class="hl_lg hl_free"><?=$h($W['free'])?></span>
				<span class="hl_lg hl_open"><?=$h($W['open'])?></span>
				<span class="hl_lg hl_ready"><?=$h($W['ready'])?></span>
				<span class="hl_lg hl_served"><?=$h($W['served'])?></span>
				<span class="hl_lg hl_bill"><?=$h($W['bill'])?></span>
			</div>
		</div>
		<div class="hall_sum"></div>
		<div class="hall_grid" aria-live="polite"></div>
	</div>
	</div>

	<div class="hl_sheet" hidden>
		<div class="hl_sheet_bg"></div>
		<div class="hl_sheet_c" role="dialog" aria-modal="true">
			<button type="button" class="hl_x" aria-label="×"><i class="fal fa-times"></i></button>
			<div class="hl_sh_body"></div>
		</div>
	</div>

<? include "../block/footer.php"; ?>

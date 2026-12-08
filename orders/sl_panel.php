<? include "../config/core.php"; // Сату ақпараты панелінің мазмұны (saleslist.js жүктейді). БҰЛ ФАЙЛ adm мен pos-та БІРДЕЙ
	if (!$user_id) exit;
	require_once __DIR__.'/sl_lib.php';
	header('Content-Type: text/html; charset=utf-8');
	echo sl::panel((int)@$_GET['id'], (int)$company);

<? // Сату тізімі (orders/sl_lib.php) үшін сайтқа тән баптау. Кассада: қайтару — осы сайттың /orders/return.php беті, төленбегенді «Төледі» дегізуге болады.
	if (!defined('SL_RETURN_URL')) define('SL_RETURN_URL', '/orders/return.php?id=');
	if (!defined('SL_CAN_PAY')) define('SL_CAN_PAY', true);

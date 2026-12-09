<? include "config/core.php";

	$core->user_unset();
	unset($_SESSION['pt_br']);
	// $_SESSION['comp'] = '';
	// $_SESSION['branch'] = '';
	// $_SESSION['catalog_id'] = '';
	header('location: /');
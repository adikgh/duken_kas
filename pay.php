<? include "config/core.php";



	// site setting
	$menu_name = 'main';
	$site_set['menu'] = false;
	$css = ['sign'];
	// $js = [''];
?>
<? include "block/header.php"; ?>

	<div class="">

      <div class="bl_c">
		  <div class="oko">
			  <div class="oko_s">
				  <div class="oko_s_name1"><?=t::w('Dear client, your subscription has expired', 'Құрметті клиент сізде қолдану уақыты аяқталған')?></div>
			  </div>
			  <div class="oko_sn">
				  <img class="lazy_img" data-src="/assets/img/bag/photo_2025-07-16_18-57-52.jpg" />
			  </div>
		  </div>
      </div>

	</div>

<? include "block/footer.php"; ?>
<? include "../config/core.php";
   if (!$user_id) { echo 'none'; exit(); } // тек кірген қызметкер
   include_once "../orders/log.php";
   require_once "../config/loyalty.php";
   require_once "../config/stop_list.php";

   // Себетке тағам қосу/өзгерту тек ашық себетке (төленбеген тапсырыс, paid = 0) жүреді.
   // Төленген тапсырыс тек «Өзгерту» бетінде (?id=..&type=ubd, JS cb_edit=1 жібереді) және жабық болмаса өзгереді.
   // Себеп (2026-11-21): сақтау жауабы кешіксе бет жаңармай қалып, батырмалардағы ескі oid арқылы
   // тағамдар бұрынғы төленген тапсырысқа қосылып кеткен (чекте артық тағам), ескі себеттен өшіру — төленген тапсырыстан өшірген.
   function cart_guard($oid) {
      $oid = (int)$oid;
      $o = $oid ? mysqli_fetch_assoc(db::query("select paid, order_status, company_id from retail_orders where id = '$oid' limit 1")) : null;
      if (!$o || (int)$o['company_id'] != (int)$GLOBALS['company']) return 'none'; // басқа компанияның тапсырысы өзгертілмейді
      if (in_array((int)$o['order_status'], [4, 5, 6, 10])) return 'locked';
      if ((int)$o['paid'] == 1 && (int)@$_POST['cb_edit'] != 1) return 'paid';
      return '';
   }
   function cart_guard_row($row_id) {
      $r = mysqli_fetch_assoc(db::query("select order_id from retail_orders_products where id = '".(int)$row_id."' limit 1"));
      return $r ? cart_guard($r['order_id']) : 'none';
   }
   
   
   // Касса қатарын жабу: тек өз, төленбеген және бос кассасы өшіріледі
   if(isset($_GET['cart_close'])) {
      require_once "../config/carts.php";
      $no = (int)@$_POST['no'];
      if (!$user_id || !$no || !carts::on($company)) exit('0');
      $cl = mysqli_fetch_assoc(db::query("select id from retail_orders where user_id = '$user_id' and company_id = '$company' and paid = 0 and cart_no = '$no' limit 1"));
      if (!$cl) exit('0');
      $cid = (int)$cl['id'];
      if (mysqli_num_rows(db::query("select id from retail_orders_products where order_id = '$cid' limit 1"))) exit('full');
      if (count(carts::open($user_id, $company)) < 2) exit('0');
      db::query("DELETE FROM `retail_orders` WHERE `id` = '$cid' and paid = 0");
      if ((int)@$_SESSION['cart_no'] == $no) unset($_SESSION['cart_no']);
      exit('yes');
   }

   // 
	if(isset($_GET['cashbox_add'])) {
      $pid = strip_tags($_POST['id']);
		$oid = strip_tags($_POST['oid']);
      if ($g = cart_guard($oid)) exit($g);
      if (stopl::is($company, (int)$pid)) exit('stop'); // стоп-листте
      if ($g = bmenu::guard_add($oid, $pid)) exit($g); // бір тапсырыс = бір точка
      $pitem_d = product::product($pid);
      if ($pitem_d['price']) $price = $pitem_d['price']; else $price = 0;
      // Опт: кг тағам — әр салмақ жеке жол (quantity 1, price = салмақ × 1 кг бағасы)
      $kg = round((float)str_replace(',', '.', (string)@$_POST['kg']), 3);
      if (@$pitem_d['unit'] === 'kg' && bt::$type && bt_has('weight_kg')) {
         if ($kg <= 0 || $kg > 100000) exit('kg');
         $ins = db::query("INSERT INTO `retail_orders_products`(`order_id`, `product_id`, `quantity`, `price`, `weight`) VALUES ('".(int)$oid."', '".(int)$pid."', 1, '".(int)round($kg * (int)$price)."', '$kg')");
         exit($ins ? 'yes' : 'none');
      }

      // Бір тапсырысқа қатар келген сұраныстар кезекпен (екі сұраныс бір уақытта келсе, тағам екі жол болып қосылмасын)
      $oid = (int)$oid; $pid = (int)$pid;
      db::query("SELECT GET_LOCK('cart_$oid', 5)");
      // Тағам себетте бар болса — тек СОЛ БІР жолдың саны +1 (бұрын бірдей тағамның барлық жолы бірден көбейетін)
      $retailop = mysqli_fetch_assoc(db::query("select id from retail_orders_products where order_id = '$oid' and product_id = '$pid' order by id asc limit 1"));
      if ($retailop) $upd = db::query("UPDATE `retail_orders_products` SET quantity = quantity + 1 WHERE `id` = '".(int)$retailop['id']."'");
      else $ins = db::query("INSERT INTO `retail_orders_products`(`order_id`, `product_id`, `quantity`, `price`) VALUES ('$oid', '$pid', 1, ".(int)$price.")");
      db::query("SELECT RELEASE_LOCK('cart_$oid')");
      if (@$upd || @$ins) echo 'yes';
      
      exit();
	}

   // cashbox_search
   if(isset($_GET['cashbox_search'])) {
		$search = strip_tags($_POST['inp']);
		$oid = strip_tags($_POST['oid']);
      if ($g = cart_guard($oid)) exit($g);

      $pitem = db::query("select * from product_item where (barcode = '$search' and barcode is not null) or (article = '$search' and article is not null)");
      if (mysqli_num_rows($pitem)) {
         $pitem_d = mysqli_fetch_assoc($pitem);
         $pitem_id = $pitem_d['id'];
         $product_d = product::product($pitem_d['product_id']);
         $product_id = $pitem_d['product_id'];
         if ($g = bmenu::guard_add($oid, $product_id)) exit($g); // бір тапсырыс = бір точка
         if ($pitem_d['price']) $price = $pitem_d['price']; else $price = 0;

         $quantity = db::query("select * from product_item_quantity where item_id = '$pitem_id' and quantity != 0 limit 1");
         if (mysqli_num_rows($quantity)) {
            $quantity = mysqli_fetch_array($quantity);
            $quantity_id = $quantity['id'];

            $retailop = db::query("select id from retail_orders_products where order_id = '$oid' and product_id = '$product_id' and product_item_id = '$pitem_id' order by id asc limit 1");
            if (mysqli_num_rows($retailop))  $upd = db::query("UPDATE `retail_orders_products` SET quantity = quantity + 1 WHERE `id` = '".(int)mysqli_fetch_assoc($retailop)['id']."'");
            else $ins = db::query("INSERT INTO `retail_orders_products`(`order_id`, `product_id`, `product_item_id`, `quantity`, `price`) VALUES ('$oid', '$product_id', '$pitem_id', 1, $price)");
            if ($upd || $ins) echo 'yes';
         } else echo 0;
      } else echo 'none';
      exit();
	}


   // cashbox_remove
	if(isset($_GET['cashbox_remove'])) {
		$id = strip_tags($_POST['id']);
      if ($g = cart_guard_row($id)) exit($g);
      $del = db::query("DELETE FROM `retail_orders_products` where id = '$id'");
      if ($del) echo 'yes';

      // $retailop_d = fun::retailop($id);
      // $pitem_id = $retailop_d['product_item_id'];
      // $qn = $retailop_d['quantity'];
      // $quantity = db::query("select * from product_item_quantity where item_id = '$pitem_id' limit 1");
      // if (mysqli_num_rows($quantity)) {
      //    $quantity = mysqli_fetch_array($quantity);
      //    $quantity_id = $quantity['id'];
      //    $upd2 = db::query("UPDATE `product_item_quantity` SET quantity = quantity + '$qn' WHERE id = '$quantity_id'");
      // }

      exit();
	}


   // cashbox_pr
	if(isset($_GET['cashbox_pr'])) {
		$id = strip_tags($_POST['id']);
		$pr = strip_tags($_POST['pr']);
      if ($g = cart_guard_row($id)) exit($g);
      $upd = db::query("UPDATE `retail_orders_products` SET price = '$pr' WHERE `id`='$id'");
      if ($upd) echo 'yes'; else echo 'none';

      exit();
	}

   // cashbox_qn
	if(isset($_GET['cashbox_qn'])) {
		$id = strip_tags($_POST['id']);
		$qn = max(1, (int)strip_tags($_POST['qn'])); // 0 не теріс сан болмайды
      if ($g = cart_guard_row($id)) exit($g);
      $retailop_d = fun::retailop($id);
      $pitem_id = $retailop_d['product_id'];
      $pitem_d = product::product($pitem_id);

      $quantity = db::query("select * from product_item_quantity where product_id = '$pitem_id' limit 1");
      if (mysqli_num_rows($quantity)) {
         $quantity = mysqli_fetch_array($quantity);
         $quantity_id = $quantity['id'];

         // $min_qn = ($quantity['quantity'] + $retailop_d['quantity']) - $qn;
         // $upd = db::query("UPDATE `product_item_quantity` SET quantity = '$min_qn' WHERE id = '$quantity_id'");
         $upd2 = db::query("UPDATE `retail_orders_products` SET quantity = '$qn' WHERE `id`='$id'");
         if ($upd2) echo 'yes'; else echo 'none';
      } else echo 0;

      exit();
	}

   // Опт: кг жолдың салмағын өзгерту (сомасы қайта есептеледі)
	if(isset($_GET['cashbox_kg'])) {
		$id = (int)@$_POST['id'];
      if ($g = cart_guard_row($id)) exit($g);
      $kg = round((float)str_replace(',', '.', (string)@$_POST['kg']), 3);
      if ($kg <= 0 || $kg > 100000) exit('kg');
      $r = fun::retailop($id);
      $p = $r ? product::product($r['product_id']) : null;
      if (!$p || @$p['unit'] !== 'kg' || !(float)@$r['weight']) exit('none');
      $upd = db::query("UPDATE `retail_orders_products` SET `weight` = '$kg', `quantity` = 1, `price` = '".(int)round($kg * (int)$p['price'])."' WHERE id = '$id'");
      exit($upd ? 'yes' : 'none');
	}

   // cashbox_plus
	if(isset($_GET['cashbox_plus'])) {
		$id = strip_tags($_POST['id']);
      if ($g = cart_guard_row($id)) exit($g);
      $upd1 = db::query("UPDATE `retail_orders_products` SET `quantity` = `quantity` + 1 WHERE id = '$id';");
      if ($upd1) echo 'yes'; else echo 'none';
      exit();
	}

   // cashbox_minus
	if(isset($_GET['cashbox_minus'])) {
		$id = strip_tags($_POST['id']);
      if ($g = cart_guard_row($id)) exit($g);
      // 1-ден төмен түспейді (интернет баяу болып бірнеше рет басылса да)
      $upd1 = db::query("UPDATE `retail_orders_products` SET `quantity` = `quantity` - 1 WHERE id = '".(int)$id."' and `quantity` > 1;");
      if ($upd1) echo 'yes'; else echo 'none';
      exit();
	}


   // cashbox_pay
	if(isset($_GET['cashbox_pay'])) {

      $cmp = fun::company($company);

		$id = strip_tags($_POST['id']);
		$total = strip_tags($_POST['total']);
		$qr = @strip_tags($_POST['qr']);
		$cash = @strip_tags($_POST['cash']);
		$delivery = @strip_tags($_POST['delivery']);
		$address = @strip_tags($_POST['address']);
		$add = @strip_tags($_POST['add']);
		// Этаж, квартира: бөлек бағандарда (курьер сайтында бөлек көрсету үшін)
		$floor = mb_substr(trim(str_replace(',', ' ', strip_tags((string)@$_POST['floor']))), 0, 10);
		$apt = mb_substr(trim(str_replace(',', ' ', strip_tags((string)@$_POST['apt']))), 0, 10);
		// Бір бағанда, үтірмен: «4 этаж, 15 кв»
		$floor_apt = implode(', ', array_filter([$floor !== '' ? $floor.' этаж' : '', $apt !== '' ? $apt.' кв' : '']));
		$preorder = @trim(strip_tags($_POST['preorder']));
		if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $preorder)) $preorder = '';
		if ($preorder && date('Y-m-d', strtotime($preorder) - 6 * 3600) > date('Y-m-d', strtotime('+7 day', time() - 6 * 3600))) $preorder = ''; // ең көбі 1 апта (жұмыс күні 06:00-де ауысады)
		$type = @strip_tags($_POST['type']);
      // Бір себет екі рет сақталмайды (жауап кешігіп қайта басылса не ескі бетте қалса): нөмір қайта берілмейді, тарих екі рет жазылмайды
      if ($type != 'ubd' && (int)@mysqli_fetch_assoc(db::query("select paid from retail_orders where id = '".(int)$id."' limit 1"))['paid'] == 1) exit('paid');
		$order_type = @strip_tags($_POST['order_type']);
		$order_branch = @strip_tags($_POST['order_branch']);
		// Бір тапсырыс = бір точка (2026-12-05): екі точканың тағамы бір тапсырыста сақталмайды/төленбейді,
		// тапсырыстың точкасы тағамдардың точкасымен бірдей болуы керек
		$ob_list = bmenu::order_branches($id);
		if (count($ob_list) > 1) exit('branch_mix');
		if ($ob_list && (int)$order_branch && (int)$order_branch != $ob_list[0]) exit('branch_mix');
		// Адрес тек курьер жеткізуге (1) керек: Собой, Кафе, Сервисте адрес жазылмайды
		$no_addr = ($order_type !== '' && (int)$order_type != 1);
		if ($no_addr) { $address = ''; $floor = ''; $apt = ''; $floor_apt = ''; }
		$service = @mysqli_real_escape_string(db::$connect, trim(strip_tags($_POST['service'])));
		$payment_method = @trim($_POST['payment_method']);
		if (!in_array($payment_method, ['transfer', 'qr', 'cash', 'mixed', 'unpaid'], true)) $payment_method = '';
		if ($payment_method == 'unpaid') { // баған ENUM болып, ішінде unpaid жоқ болса — жазбаймыз
			$pm_col = mysqli_fetch_assoc(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'payment_method'"));
			if (!$pm_col || (stripos($pm_col['Type'], 'enum') === 0 && stripos($pm_col['Type'], "'unpaid'") === false)) $payment_method = '';
		}
		$transfer = (int)@$_POST['transfer'];
		$prepay = (int)@$_POST['prepay'];
		$red = (int)@$_POST['red'];
		$prepay_method = @trim($_POST['prepay_method']);
		if (!in_array($prepay_method, ['transfer', 'qr', 'cash', 'red', 'mix'], true)) $prepay_method = '';
		// Кейтеринг (2026-12-08): предоплата тек Kaspi арқылы (QR не аударым)
		if ($prepay > 0 && class_exists('bt', false) && bt::$type && bt_has('guests') && bt_has('prepay') && !in_array($prepay_method, ['qr', 'transfer'], true)) exit('kaspi_only');
		// 2026-12-01 (user): RED % енді тек жазылған предоплатаға қосылады (мыс. тағам 4 490 RED-пен, жеткізу басқа түрмен).
		// Касса предоплатаны (сома + үстеме), pay_red-ті (үстеме) және total-ды өзі есептеп жібереді — сервер толық сомаға мәжбүрлемейді.
		// Тек қате мәннен қорғаныс: предоплата жалпы сомадан аспайды.
		if ($prepay_method == 'red' && $prepay > (int)$total && (int)$total > 0) $prepay = (int)$total;
		// $ynd = @strip_tags($_POST['ynd']);

		$phone = @strip_tags($_POST['phone']);
      $phone2 = substr($phone, 1);

      // Предзаказ: ins_dt = предзаказ уақыты. Нөмірі: бүгінге болса — бүгінгі жалпы ретпен (15-тен соң 16),
      // басқа күнге болса — сол күннің ретімен (1, 2, ...)
      $ins_dt = $datetime; $n_start = $start_cdate; $n_end = $end_cdate;
      $pre_today = true;
      if ($preorder) {
         $ins_dt = $preorder.':00';
         $pre_today = ($ins_dt >= $start_cdate && $ins_dt < $end_cdate); // бүгінгі жұмыс күні: 06:00 – ертеңгі 06:00
         if (!$pre_today) {
            $n_start = date('Y-m-d 06:00:00', strtotime($ins_dt.' -6 hours'));
            $n_end = date('Y-m-d 06:00:00', strtotime($n_start.' +1 day'));
         }
      }
      $cashbox_number = product::next_number_order($n_start, $n_end, $company, $order_branch);
      if (order_log_on()) {
         // Әр тапсырыс қай күннің ретіне жатады: кәдімгі — ins_dt күні; предзаказ «бүгінге» болса — қабылданған күні
         // (қабылданған уақыты тарихтағы «created»), басқа күнге болса — предзаказ күні
         $pre_w = "(o.preorder_dt is not null and o.preorder_dt != '')";
         $acc = "coalesce(l.ins_dt, o.ins_dt)";
         $tt = "(date($acc) = date(o.ins_dt) or date($acc - interval 6 hour) = date(o.ins_dt - interval 6 hour))";
         $nq = mysqli_fetch_assoc(db::query("select max(o.number) m from retail_orders o left join retail_orders_log l on l.order_id = o.id and l.field = 'created'
            where o.company_id = '$company'".(fun::onum_mode($company) == 1 ? '' : " and o.branch_id = '".(int)$order_branch."'")." and o.id != '".(int)$id."'
            and ((not $pre_w and o.ins_dt BETWEEN '$n_start' and '$n_end')
              or ($pre_w and $tt and $acc BETWEEN '$n_start' and '$n_end')
              or ($pre_w and not $tt and o.ins_dt BETWEEN '$n_start' and '$n_end'))"));
         $cashbox_number = (int)@$nq['m'] + 1;
      }
      $log_before = order_row($id); // тарих үшін: өзгеріске дейінгі күйі
      if ($type == 'ubd' && in_array((int)@$log_before['order_status'], [4, 5, 6, 10])) { echo 'locked'; exit(); } // жабық тапсырыс өзгертілмейді

      // Өзгерткенде предзаказ басқа жұмыс күніне ауысса (мыс. кеше жасалған тапсырыс бүгінге предзаказ болды),
      // нөмірі сол күннің ретімен қайта беріледі. Әйтпесе кешегі нөмір (19) бүгінгі ретке кіріп, бүгін 20-дан басталып кетеді.
      $renum = false;
      $old_dt = $type == 'ubd' && $preorder ? (string)@mysqli_fetch_assoc(db::query("SELECT `ins_dt` FROM `retail_orders` WHERE `id` = '".(int)$id."'"))['ins_dt'] : '';
      if ($old_dt) {
         $bd_old = date('Y-m-d', strtotime($old_dt) - 6 * 3600);
         $bd_new = date('Y-m-d', strtotime($ins_dt) - 6 * 3600);
         $renum = ($bd_old != $bd_new);
      }

      if ($type != 'ubd') {
         $upd = db::query("UPDATE `retail_orders` SET `number` = '$cashbox_number', `branch_id` = '$order_branch', `paid` = 1, `total` = '$total', `ins_dt` = '$ins_dt', `upd_dt` = '$datetime' WHERE `id`='$id' and `paid` = 0");
         // Екі сұраныс қатар келсе (екі рет басу): тек біреуі өтеді, екіншісі нөмір, тарих, чат хабарын қайталамайды
         if (!$upd || mysqli_affected_rows(db::$connect) < 1) exit('paid');
      } elseif ($renum) {
         $upd = db::query("UPDATE `retail_orders` SET `number` = '$cashbox_number', `paid` = 1, `total` = '$total', `ubd` = `ubd` + 1, `upd_dt` = '$datetime' WHERE `id`='$id'");
      } else {
         $upd = db::query("UPDATE `retail_orders` SET `paid` = 1, `total` = '$total', `ubd` = `ubd` + 1, `upd_dt` = '$datetime' WHERE `id`='$id'");
      }

      
      if ($qr) $upd = db::query("UPDATE `retail_orders` SET `pay_qr` = '$qr', `upd_dt` = '$datetime' WHERE `id`='$id'");
      else $upd = db::query("UPDATE `retail_orders` SET `pay_qr` = 0, `upd_dt` = '$datetime' WHERE `id`='$id'");
      
      // if ($delivery) $upd = db::query("UPDATE `retail_orders` SET `pay_delivery` = '$delivery', `order_type` = 1, `upd_dt` = '$datetime' WHERE `id`='$id'");
      // else $upd = db::query("UPDATE `retail_orders` SET `pay_delivery` = 0, `order_type` = 2, `upd_dt` = '$datetime' WHERE `id`='$id'");
      if ($delivery) $upd = db::query("UPDATE `retail_orders` SET `pay_delivery` = '$delivery',`upd_dt` = '$datetime' WHERE `id`='$id'");
      if ($order_type) $upd = db::query("UPDATE `retail_orders` SET `order_type` = $order_type, `upd_dt` = '$datetime' WHERE `id`='$id'");

      // Төлем түрі (Кафе): payment_method (transfer / qr / cash / mixed), аударым сомасы pay_transfer бағанына (бағаны бар болса)
      if ($payment_method !== '') {
         $upd = db::query("UPDATE `retail_orders` SET `payment_method` = '$payment_method', `upd_dt` = '$datetime' WHERE `id`='$id'");
         if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_transfer'"))) {
            $upd = db::query("UPDATE `retail_orders` SET `pay_transfer` = '$transfer', `upd_dt` = '$datetime' WHERE `id`='$id'");
         }
      }

      // Предоплата бөлек: pay_prepay (сома) және prepay_method (transfer / qr), бағандары бар болса
      if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_prepay'"))) {
         $upd = db::query("UPDATE `retail_orders` SET `pay_prepay` = '$prepay', `upd_dt` = '$datetime' WHERE `id`='$id'");
      }
      if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'prepay_method'"))) {
         $pm_val = $prepay_method !== '' ? "'$prepay_method'" : 'NULL';
         $upd = db::query("UPDATE `retail_orders` SET `prepay_method` = $pm_val, `upd_dt` = '$datetime' WHERE `id`='$id'");
      }

      // RED (қызмет ақысы) сомасы бөлек: pay_red бағаны бар болса
      if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_red'"))) {
         $upd = db::query("UPDATE `retail_orders` SET `pay_red` = '$red', `upd_dt` = '$datetime' WHERE `id`='$id'");
      }

      // Ресторан сервис % (2026-12-08): тек Залда (4), касса есептейді (тағам сомасының company.service_pct пайызы), жалпы сомаға кіреді
      $svc = (int)$order_type == 4 ? max(0, (int)@$_POST['svc']) : 0;
      if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_service'"))) db::query("UPDATE `retail_orders` SET `pay_service` = '$svc' WHERE `id`='$id'");

      // Үстел (тек Залда түрі): компанияның белсенді үстелі болса жазылады, атауы тапсырыста сақталады
      require_once __DIR__.'/../config/tables.php';
      $tb_name = '';
      if (tbl::ok() && ($order_type != 4 || isset($_POST['table_id']))) {
         $tb = ($order_type == 4 && (int)@$_POST['table_id']) ? tbl::get($company, (int)$_POST['table_id']) : null;
         if ($tb && (int)$tb['arh']) $tb = null;
         $tb_id = $tb ? (int)$tb['id'] : null; $tb_name = $tb ? $tb['name'] : null;
         $st = mysqli_prepare(db::$connect, "UPDATE `retail_orders` SET `table_id` = ?, `table_name` = ? WHERE `id` = ?");
         $oid = (int)$id;
         mysqli_stmt_bind_param($st, 'isi', $tb_id, $tb_name, $oid);
         mysqli_stmt_execute($st);
         $tb_name = (string)$tb_name;
      }

      // Сервис (Яндекс / Глово / Волт / басқа): retail_orders.service бағаны бар болса ғана жазылады
      if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'service'"))) {
         $service_val = ($order_type == 3 && $service !== '') ? "'$service'" : 'NULL';
         $upd = db::query("UPDATE `retail_orders` SET `service` = $service_val, `upd_dt` = '$datetime' WHERE `id`='$id'");
      }


      if ($cash) $upd = db::query("UPDATE `retail_orders` SET `pay_cash` = '$cash', `upd_dt` = '$datetime' WHERE `id`='$id'");
      else $upd = db::query("UPDATE `retail_orders` SET `pay_cash` = 0, `upd_dt` = '$datetime' WHERE `id`='$id'");

      if ($phone) $upd = db::query("UPDATE `retail_orders` SET `phone` = '$phone2', `upd_dt` = '$datetime' WHERE `id`='$id'");
      if ($address) $upd = db::query("UPDATE `retail_orders` SET `address` = '$address', `upd_dt` = '$datetime' WHERE `id`='$id'");
      elseif ($no_addr) $upd = db::query("UPDATE `retail_orders` SET `address` = NULL, `upd_dt` = '$datetime' WHERE `id`='$id'");
      if ($add) $upd = db::query("UPDATE `retail_orders` SET `additional` = '$add', `upd_dt` = '$datetime' WHERE `id`='$id'");
      $fa_e = function ($v) { return $v === '' ? 'NULL' : "'".mysqli_real_escape_string(db::$connect, $v)."'"; };
      if ((isset($_POST['floor']) || $no_addr) && mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'floor_apt'"))) {
         db::query("UPDATE `retail_orders` SET `floor_apt` = ".$fa_e(trim($floor_apt))." WHERE `id`='".(int)$id."'");
      }
      if ($preorder) $upd = db::query("UPDATE `retail_orders` SET `preorder_dt` = '$preorder', `ins_dt` = '$preorder:00', `upd_dt` = '$datetime' WHERE `id`='$id'");
      
      // if ($ynd) $upd = db::query("UPDATE `retail_orders` SET `order_type` = 3, `upd_dt` = '$datetime' WHERE `id`='$id'");
      


      // Клиент: company_client кестесіне бірден қосу/жаңарту (нөмір 10 санға келтіріледі)
      $cl_ph = preg_replace('/\D+/', '', (string)$phone);
      if (strlen($cl_ph) == 11 && ($cl_ph[0] == '8' || $cl_ph[0] == '7')) $cl_ph = substr($cl_ph, 1);
      if (strlen($cl_ph) == 10 && $cl_ph[0] == '7' && mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_client'"))) {
         $cl_cmp = (int)$company;
         $cl_addr = trim(preg_replace('/\s+/', ' ', (string)$address));
         $cl_has_list = mysqli_num_rows(db::query("SHOW COLUMNS FROM `company_client` LIKE 'addresses'"));
         $cl = mysqli_fetch_assoc(db::query("select * from company_client where company_id = '$cl_cmp' and phone = '$cl_ph' limit 1"));
         $cl_e = function ($v) { return mysqli_real_escape_string(db::$connect, (string)$v); };
         if (!$cl) {
            db::query("INSERT IGNORE INTO `company_client` (`company_id`, `phone`, `address`, `first_dt`, `last_dt`, `ins_dt`)
               VALUES ('$cl_cmp', '$cl_ph', ".($cl_addr !== '' ? "'".$cl_e($cl_addr)."'" : 'NULL').", '$ins_dt', '$ins_dt', '$datetime')");
            $cl = mysqli_fetch_assoc(db::query("select * from company_client where company_id = '$cl_cmp' and phone = '$cl_ph' limit 1"));
         }
         // клиентті user-ге байлау (user = барлық адам, телефон 10 сан)
         if ($cl && empty($cl['user_id'])) {
            db::query("INSERT IGNORE INTO `user` (`name`, `phone`) VALUES ('', '$cl_ph')");
            $cl_u = mysqli_fetch_assoc(db::query("select id from `user` where phone = '$cl_ph' limit 1"));
            if ($cl_u) db::query("UPDATE `company_client` SET `user_id` = '".(int)$cl_u['id']."' WHERE `id` = '".(int)$cl['id']."'");
         }
         if ($cl) {
            $set = ["`upd_dt` = '$datetime'"];
            if ($cl_addr !== '') $set[] = "`address` = '".$cl_e($cl_addr)."'"; // соңғы адрес
            if (!$cl['last_dt'] || $cl['last_dt'] < $ins_dt) $set[] = "`last_dt` = '$ins_dt'";
            if ($cl_addr !== '' && array_key_exists('floor_apt', $cl)) { $set[] = "`floor_apt` = ".$fa_e(trim($floor_apt)); } // соңғы адрестікі
            // Барлық адрестер бір бағанда, «; » белгісімен (қайталанбайды)
            if ($cl_has_list && $cl_addr !== '') {
               $list = trim((string)$cl['addresses']);
               if (mb_stripos('; '.$list.'; ', '; '.$cl_addr.'; ') === false) {
                  $list = $list === '' ? $cl_addr : $list.'; '.$cl_addr;
                  $set[] = "`addresses` = '".$cl_e($list)."'";
               }
            }
            db::query("UPDATE `company_client` SET ".implode(', ', $set)." WHERE `id` = '".(int)$cl['id']."'");
            if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'client_id'"))) {
               db::query("UPDATE `retail_orders` SET `client_id` = '".(int)$cl['id']."' WHERE `id` = '".(int)$id."'");
            }
         }
      }

      // Акция (касса promo.js promo=1 жібергенде): жеңілдікті сервер тағам сомасынан қайта есептейді,
      // касса шегергенімен айырмасы болса жалпы сомаға түзетеді
      $pr_disc = 0; $pr_name = '';
      if (isset($_POST['promo'])) {
         require_once "../config/promo.php";
         if (promo::on()) {
            $pr_disc = promo::order_save($company, $id, (int)@$_POST['promo_id']);
            $pr_diff = max(0, (int)@$_POST['promo_disc']) - $pr_disc;
            if ($pr_diff) { $total = max(0, (int)$total + $pr_diff); db::query("UPDATE `retail_orders` SET `total` = '".(int)$total."' WHERE `id` = '".(int)$id."'"); }
            if ($pr_disc) { $pr_o = mysqli_fetch_assoc(db::query("select promo_name, promo_percent from retail_orders where id = '".(int)$id."'")); $pr_name = promo::label($pr_o['promo_name'], $pr_o['promo_percent']); }
         }
      }

      // Лоялдық: кэшбэкпен төлеу және сыйлық (касса loyalty.js lc=1 жібергенде ғана)
      $lc_cb = 0; $lc_gift = '';
      if (isset($_POST['lc']) && loyalty::on()) {
         $lc_want = max(0, (int)@$_POST['cashback']);
         $lc_cb = loyalty::order_save($company, $id, $lc_want, (int)@$_POST['gift'], $user_id);
         // касса шегерген сома мен сервер жазғаны сәйкес болмаса (баланс жетпесе, сыйлық келмесе) — айырмасы жалпы сомаға қайта қосылады
         $lc_diff = ($lc_want - $lc_cb) + (max(0, (int)@$_POST['gift_disc']) - (int)loyalty::$gift_discount);
         if ($lc_diff) { $total = max(0, (int)$total + $lc_diff); db::query("UPDATE `retail_orders` SET `total` = '".(int)$total."' WHERE `id` = '".(int)$id."'"); }
         $lc_o = mysqli_fetch_assoc(db::query("select gift_name from retail_orders where id = '".(int)$id."'"));
         $lc_gift = (string)@$lc_o['gift_name'];
      }

      // Тарих: жаңа тапсырыс не өзгертілген өрістер (ескі → жаңа), тағамдар тізімі
      if (order_log_on()) {
         $log_after = order_row($id);
         if ($type != 'ubd') {
            order_log($id, 'created', '', '#'.$cashbox_number);
            order_log($id, 'status', '', @$log_after['order_status']);
         } else {
            foreach (['order_type','branch_id','phone','address','floor_apt','additional','preorder_dt','total','pay_delivery','pay_qr','pay_cash','pay_prepay','prepay_method','payment_method','pay_transfer','pay_red','service','table_name','promo_name','promo_discount','order_status'] as $lf) {
               if (array_key_exists($lf, (array)$log_after)) order_log($id, $lf == 'order_status' ? 'status' : $lf, @$log_before[$lf], @$log_after[$lf]);
            }
         }
         $snap = order_items_snap($id);
         $prev = mysqli_fetch_assoc(db::query("select new_value from retail_orders_log where order_id = '".(int)$id."' and field = 'items' order by id desc limit 1"));
         order_log($id, 'items', $prev ? $prev['new_value'] : '', $snap);
      }

      // Жауапты бірден қайтарамыз (чек кідірмейді), Telegram артынан фонда жіберіледі
      $resp = $upd ? 'yes' : 'error';
      ignore_user_abort(true);
      set_time_limit(60);
      if (session_status() == PHP_SESSION_ACTIVE) session_write_close();
      if (function_exists('fastcgi_finish_request')) {
         echo $resp;
         fastcgi_finish_request();
      } else {
         while (ob_get_level()) ob_end_clean();
         header('Connection: close');
         header('Content-Encoding: none');
         header('Content-Length: '.strlen($resp));
         echo $resp;
         flush();
      }

      if (class_exists('bt') && $order_branch) $cmp = bt::ot((int)$cmp['id'], (int)$order_branch, $cmp); // 2+ точка: точканың Telegram тобы
      if ($type != 'ubd' && $cmp['chat_send'] == 1) {
         $chat_id = $cmp['chat_id'];
         $tg = function ($v) { return htmlspecialchars(trim(strip_tags((string)$v)), ENT_QUOTES, 'UTF-8'); };
         $tg_sum = function ($v) { return number_format((int)$v, 0, '', ' ').' тг'; };
         $type_names = [1 => 'Жеткізу', 2 => 'Өзімен', 3 => 'Сервис', 4 => 'Кафе'];
         $pm_names = ['transfer' => 'Аударым', 'qr' => 'Kaspi QR', 'cash' => 'Қолма-қол', 'red' => 'RED', 'mix' => 'Аралас', 'mixed' => 'Аралас'];
         $branch_d = $order_branch ? fun::branch($order_branch) : null;
         $branch_cnt = mysqli_num_rows(db::query("select id from company_branch where company_id = '".(int)$cmp['id']."'"));

         // Тауарлар тізімі
         $items = ''; $items_sum = 0;
         $op = db::query("select * from retail_orders_products where order_id = '$id' order by ins_dt asc");
         while ($op_d = mysqli_fetch_assoc($op)) {
            $pr_d = product::product($op_d['product_id']);
            $line_sum = (int)$op_d['price'] * (int)$op_d['quantity'];
            $items_sum += $line_sum;
            $items .= "• ".$tg($pr_d['name_kz'] ?: $pr_d['name_ru']).": ".(int)$op_d['quantity']." × ".$tg_sum($op_d['price'])." = ".$tg_sum($line_sum)."\n";
         }

         $txt = "<b>Тапсырыс:</b> #".$tg(fun::onum_pfx($order_branch).$cashbox_number)."\n";
         $info = [
            'Точка'      => ($branch_d && $branch_cnt > 1) ? $branch_d['name'] : '',
            'Формат'     => ($type_names[(int)$order_type] ?? '').($order_type == 3 && $service !== '' ? ' ('.$service.')' : ''),
            'Үстел'      => $tb_name,
            'Телефон'    => (strlen(preg_replace('/\D+/', '', (string)$phone)) > 4 ? $phone : ''),
            'Адрес'      => $address,
            'Этаж, кв'   => $floor_apt,
            'Қосымша'    => $add,
            'Предзаказ'  => $preorder,
         ];
         foreach ($info as $k => $v) if (trim((string)$v) !== '' && $v !== '0') $txt .= "<b>$k:</b> ".$tg($v)."\n";

         if ($items) $txt .= "\n<b>Тауарлар:</b>\n".$items;
         if ($lc_gift !== '') $txt .= "🎁 <b>Сыйлық:</b> ".$tg($lc_gift)."\n";

         $txt .= "\n";
         if ($items_sum) $txt .= "<b>Тауар сомасы:</b> ".$tg_sum($items_sum)."\n";
         if ((int)$delivery) $txt .= "<b>Жеткізу:</b> ".$tg_sum($delivery)."\n";
         if ($red) $txt .= "<b>RED:</b> ".$tg_sum($red)."\n";
         if (!empty($svc)) $txt .= "<b>Сервис:</b> ".$tg_sum($svc)."\n";
         if ($pr_disc) $txt .= "<b>Акция (".$tg($pr_name)."):</b> −".$tg_sum($pr_disc)."\n";
         if (loyalty::$gift_discount) $txt .= "<b>Сыйлық жеңілдігі:</b> −".$tg_sum(loyalty::$gift_discount)."\n";
         if ($lc_cb) $txt .= "<b>Кэшбэкпен:</b> −".$tg_sum($lc_cb)."\n";
         $txt .= "<b>Жалпы:</b> ".$tg_sum($total)."\n";

         $pay = '';
         if ($prepay) $pay .= "<b>Предоплата:</b> ".$tg_sum($prepay).($prepay_method ? ' ('.$pm_names[$prepay_method].')' : '')."\n";
         if ((int)$transfer) $pay .= "<b>Аударым:</b> ".$tg_sum($transfer)."\n";
         if ((int)$qr) $pay .= "<b>Kaspi QR:</b> ".$tg_sum($qr)."\n";
         if ((int)$cash) $pay .= "<b>Қолма-қол:</b> ".$tg_sum($cash)."\n";
         if ($payment_method) $pay .= "<b>Төлем түрі:</b> ".$pm_names[$payment_method]."\n";
         if ($pay) $txt .= "\n".$pay;

         // URL запроса
         $url = "https://api.telegram.org/bot{$token}/sendMessage";

         // Настройки curl
         $ch = curl_init();
         curl_setopt($ch, CURLOPT_URL, $url);
         curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
         curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
         curl_setopt($ch, CURLOPT_TIMEOUT, 15);
         curl_setopt($ch, CURLOPT_POST, true);
         curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'chat_id'    => $chat_id,
            'parse_mode' => 'html',
            'text'       => $txt
         ]);
         $response = curl_exec($ch);
         if (curl_errno($ch)) error_log('telegram: ' . curl_error($ch));
         curl_close($ch);
      }

      exit();
	}

















   // product_add
	if(isset($_GET['product_add'])) {
      $article = strip_tags($_POST['article']);
		$barcode = strip_tags($_POST['barcode']);
		$quantity = strip_tags($_POST['quantity']);
		$price = strip_tags($_POST['price']);
      $oid = strip_tags($_POST['oid']);
		$name = strip_tags($_POST['name']);
      if ($g = cart_guard($oid)) exit($g);
		$warehouses_id = 5;
		
      $id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product`")))['max(id)'] + 1;
      $ins = db::query("INSERT INTO `product`(`id`, `arh`) VALUES ('$id', 1)");
      if ($ins) {
         if ($name) $sql = db::query("UPDATE `product` SET `name_kz` = '$name', `name_ru` = '$name' WHERE `id`='$id'");

			$item_id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product_item`")))['max(id)'] + 1;
         $ins_item = db::query("INSERT INTO `product_item`(`id`, `product_id`, `arh`) VALUES ('$item_id', '$id', 1)");
			if ($ins_item) {
				if ($article) $sql = db::query("UPDATE `product_item` SET `article`='$article' WHERE id = '$item_id'");
				if ($barcode) $sql = db::query("UPDATE `product_item` SET `barcode`='$barcode' WHERE id = '$item_id'");
				if ($price) $sql = db::query("UPDATE `product_item` SET `price`='$price' WHERE id = '$item_id'"); else $price = 0;

				if ($quantity) {
               $view_id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product_item_quantity`")))['max(id)'] + 1;
               $ins_view = db::query("INSERT INTO `product_item_quantity`(`id`, `product_id`, `item_id`, `warehouses_id`, `quantity`) VALUES ('$view_id', '$id', '$item_id', '$warehouses_id', '$quantity')");
               $ins = db::query("INSERT INTO `retail_orders_products`(`order_id`, `product_id`, `product_item_id`, `quantity`, `price`) VALUES ('$oid', '$id', '$item_id', '$quantity', '$price')");
            }
			}

         echo 'yes';
      } else echo 'error';

      exit();
	}









   // 
   if(isset($_GET['product_add_arh'])) {
      $catalog = strip_tags($_POST['catalog']);
		$brand = strip_tags($_POST['brand']);
		$purchase_price = strip_tags($_POST['purchase_price']);
		$discount_price = strip_tags($_POST['discount_price']);
		$img = strip_tags($_POST['img']);
		$color = strip_tags($_POST['color']);
		$size = strip_tags($_POST['size']);
		$warehouses_id = strip_tags($_POST['warehouses']);

      if ($catalog) $sql = db::query("UPDATE `product` SET `catalog_id`='$catalog' WHERE `id`='$id'");
      if ($brand) {
         $brand_id = product::pr_brand_name($brand);
         if ($brand_id == 0) {
            $brand_id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product_ch_brand`")))['max(id)'] + 1;
            $ins = db::query("INSERT INTO `product_ch_brand`(`id`, `name`) VALUES ('$brand_id', '$brand')");
         }
         $upd = db::query("UPDATE `product` SET `brand_id`='$brand_id' WHERE `id`='$id'");
      }

      if ($purchase_price) $sql = db::query("UPDATE `product_item` SET `purchase_price`='$purchase_price' WHERE id = '$item_id'");
      if ($discount_price) $sql = db::query("UPDATE `product_item` SET `discount_price`='$discount_price' WHERE id = '$item_id'");
      if ($img) $sql = db::query("UPDATE `product_item` SET `img`='$img' WHERE id = '$item_id'");
      if ($color) {
         $color_id = product::pr_color_name($color);
         if ($color_id == 0) {
            $color_id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product_item_color`")))['max(id)'] + 1;
            $ins = db::query("INSERT INTO `product_item_color`(`id`, `name_ru`) VALUES ('$color_id', '$color')");
         }
         $upd = db::query("UPDATE `product_item` SET `color_id` = '$color_id' WHERE id = '$item_id'");
      }
      if ($size) {
         $size_id = product::pr_size_name($size);
         if ($size_id == 0) {
            $size_id = (mysqli_fetch_assoc(db::query("SELECT max(id) FROM `product_item_size`")))['max(id)'] + 1;
            $ins = db::query("INSERT INTO `product_item_size`(`id`, `name`) VALUES ('$size_id', '$size')");
         }
         $upd = db::query("UPDATE `product_item` SET `size_id` = '$size_id' WHERE id = '$item_id'");
      }
   
   }




  // cashbox_plus
	// Нөмір бойынша бұрынғы адрес: алдымен client, болмаса соңғы тапсырыс
	if(isset($_GET['phone_addr'])) {
		$d = preg_replace('/\D+/', '', (string)@$_POST['phone']);
		if (strlen($d) == 11 && ($d[0] == '8' || $d[0] == '7')) $d = substr($d, 1);
		$res = ['address' => '', 'name' => ''];
		if (strlen($d) == 10) {
			$cmp = (int)$company;
			if (mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_client'"))) {
				$cl = db::query("select * from company_client where company_id = '$cmp' and phone = '$d' and archive = 0 limit 1");
				if ($cl && $c = mysqli_fetch_assoc($cl)) $res = ['address' => (string)$c['address'], 'name' => (string)$c['name'], 'floor' => preg_match('/(\S+) этаж/u', (string)@$c['floor_apt'], $m1) ? $m1[1] : '', 'apt' => preg_match('/(\S+) кв/u', (string)@$c['floor_apt'], $m2) ? $m2[1] : ''];
			}
			if ($res['address'] == '') {
				$ro = db::query("select address from retail_orders where company_id = '$cmp' and phone like '%$d' and address is not null and address <> '' order by ins_dt desc limit 1");
				if ($ro && $r = mysqli_fetch_assoc($ro)) $res['address'] = (string)$r['address'];
			}
		}
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($res, JSON_UNESCAPED_UNICODE);
		exit();
	}

	if(isset($_GET['search_now'])) {
		$search = strip_tags($_POST['inp']);
      $search2 = substr($search, 1);
      $order = db::query("select * from retail_orders where ins_dt BETWEEN '$start_cdate' and '$end_cdate' and `phone` LIKE '%$search2%' limit 1");
      if (mysqli_num_rows($order)) echo 'yes';
      else echo 'none';
      exit();
	}



   
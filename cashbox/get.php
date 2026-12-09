<? include "../config/core.php";
   if (!$user_id) { echo 'none'; exit(); } // тек кірген қызметкер
   include_once "../orders/log.php";
   require_once "../config/loyalty.php";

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

   // Сканер: дәл штрихкод (тек осы компания) → тауар. Данамен сатылатыны төмендегі cashbox_add жолымен (баға, бір жолдың саны +1,
   // бір тапсырыс = бір точка) себетке 1 қосылады — логика қайталанбайды. Кг тағам: JS салмақ сұрайды да, сол cashbox_add-ты өзі шақырады.
   // Жауап: yes | nf (табылмады) | kg:{id,price,nm} | cashbox_add кодтары (paid, locked, branch …)
   if (isset($_GET['scan'])) {
      require_once "../config/barcode.php";
      $oid = strip_tags((string)@$_POST['oid']);
      if ($g = cart_guard($oid)) exit($g);
      $sp = bc::find($company, @$_POST['code'], bmenu::sql('p.'));
      // Дәл штрихкод жоқ болса — таразы жапсырмасы (префикс + PLU + салмақ/баға): кг тауар салмақ сұралмай бірден жол болып қосылады
      if (!$sp && ($wb = bc::parse_weight($company, @$_POST['code'])) && ($sp = bc::plu_find($company, $wb['plu'], bmenu::sql('p.'))) && @$sp['unit'] === 'kg') {
         if ($g = bmenu::guard_add($oid, $sp['id'])) exit($g);
         ppt::use_order($oid); // Оптом / Розница: себеттің точкасының бағасы
         $per = ppt::price($sp);
         if ($wb['type'] == 'weight') { $kg = $wb['kg']; $sum = (int)round($kg * $per); }
         else { $kg = (int)$sp['price'] > 0 ? round((int)$wb['sum'] / (int)$sp['price'], 3) : 0; $sum = (int)round($kg * $per); } // жапсырма сомасы бөлшек бағамен басылған
         // бағасы 0 (салмақ белгісіз) не шектен тыс: бұрынғы салмақ терезесі
         if ($kg <= 0 || $kg > 100000) exit('kg:'.json_encode(['id' => (int)$sp['id'], 'price' => $per, 'nm' => strip_tags((string)$sp['name_kz'])], JSON_UNESCAPED_UNICODE));
         stk::q("INSERT INTO `retail_orders_products` (`order_id`, `product_id`, `quantity`, `price`, `weight`) VALUES (?, ?, 1, ?, ?)", [(int)$oid, (int)$sp['id'], $sum, (string)$kg]);
         exit('yes:'.(int)$sp['id']); // жол жарықтандырылады
      }
      if (!$sp) exit('nf');
      ppt::use_order($oid);
      if (un::frac(@$sp['unit'])) exit('kg:'.json_encode(['id' => (int)$sp['id'], 'price' => ppt::price($sp), 'u' => un::lbl($sp['unit']), 'nm' => strip_tags((string)$sp['name_kz'])], JSON_UNESCAPED_UNICODE));
      $_POST['id'] = (string)(int)$sp['id']; $_POST['oid'] = $oid; $_GET['cashbox_add'] = 1; $scan_pid = (int)$sp['id'];
   }

   // 
	if(isset($_GET['cashbox_add'])) {
      $pid = strip_tags($_POST['id']);
		$oid = strip_tags($_POST['oid']);
      if ($g = cart_guard($oid)) exit($g);
      if ($g = bmenu::guard_add($oid, $pid)) exit($g); // бір тапсырыс = бір точка
      $pitem_d = product::product($pid);
      ppt::use_order($oid); // Оптом / Розница: себеттің точкасының бағасы (бос болса — бөлшек)
      $price = $pitem_d ? ppt::price($pitem_d) : 0;
      // Опт: кг тағам — әр салмақ жеке жол (quantity 1, price = салмақ × 1 кг бағасы)
      $kg = round((float)str_replace(',', '.', (string)@$_POST['kg']), 3);
      if (un::frac(@$pitem_d['unit'])) {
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
      if (@$upd || @$ins) echo 'yes'.(isset($scan_pid) ? ':'.$scan_pid : ''); // сканер: yes:<тауар id>
      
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


   // Жол бағасын өзгерту не жол жеңілдігі (2026-12-09). mode: price (жаңа баға, рұқсат «price») | pct | amt (жеңілдік, рұқсат «discount»).
   // Рұқсаты жоқ кассир басқа қызметкердің PIN-ін жібереді (pin). Бастапқы баға price0-де қалады, өзгеріс тарихқа жазылады.
   // Жауап: yes | perm | pin_bad | pin_lock | val | kg | paid | locked | none
	if(isset($_GET['cashbox_pr'])) {
      require_once "../config/perm.php";
		$id = (int)@$_POST['id'];
      if ($g = cart_guard_row($id)) exit($g);
      $r = fun::retailop($id);
      if (!$r) exit('none');
      if ((float)@$r['weight'] > 0) exit('kg'); // кг жолдың сомасы салмақтан есептеледі
      $has_p0 = array_key_exists('price0', $r);
      $base = $has_p0 && $r['price0'] !== null ? (int)$r['price0'] : (int)$r['price'];
      $mode = (string)@$_POST['mode']; if (!in_array($mode, ['price', 'pct', 'amt'], true)) $mode = 'price';
      $v = (float)str_replace([',', ' '], ['.', ''], (string)@$_POST['val']);
      if ($v < 0 || $v > 100000000) exit('val');
      if ($mode == 'price') $pr = (int)round($v);
      elseif ($mode == 'pct') { if ($v > 100) exit('val'); $pr = $base - (int)round($base * $v / 100); }
      else { if ($v > $base) exit('val'); $pr = $base - (int)round($v); }
      $pr = max(0, $pr);
      if ($pr == (int)$r['price']) exit('yes');
      $who = true;
      if ($pr != $base) { // бастапқы бағаға қайтару рұқсатсыз
         $who = perm::check($company, $user_id, $mode == 'price' ? 'price' : 'discount', (string)@$_POST['pin']);
         if ($who !== true && !is_array($who)) exit($who);
      }
      $p0 = $pr == $base ? null : $base;
      if ($has_p0) $upd = stk::q("UPDATE `retail_orders_products` SET `price` = ?, `price0` = ? WHERE `id` = ?", [$pr, $p0, $id]);
      else $upd = stk::q("UPDATE `retail_orders_products` SET `price` = ? WHERE `id` = ?", [$pr, $id]);
      $pd = product::product($r['product_id']);
      $nm = trim(html_entity_decode(strip_tags((string)@$pd['name_ru'])));
      $nw = $nm.': '.$pr.($mode == 'pct' && $pr != $base ? ' (−'.rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.').'%)' : '').(is_array($who) ? ' · PIN: '.$who['name'] : '');
      order_log((int)$r['order_id'], $mode == 'price' ? 'line_price' : 'line_disc', $nm.': '.(int)$r['price'], $nw);
      exit($upd ? 'yes' : 'none');
	}

   // Әмбебап тауар (2026-12-09): базада жоқ тауарды атауы мен бағасын қолмен жазып сату. Рұқсат «price» (жоқ болса PIN).
   // Жасырын тауар жасалады (product.arh = 2): админ тізімінде, кассада, складта көрінбейді, чек пен есепте атауымен шығады.
   // Жауап: yes:<тауар id> | val | perm | pin_bad | pin_lock | paid | locked | none
	// «+ Тауар қосу» (кассадан, 2026-12-09): жаңа тауар → padd::create (API product_add.php-мен бір функция), сосын себетке қосылады (JS).
	// Кассаға кіретін кез келген лауазым, PIN-сіз; кассадан өшіру жоқ. Бастапқы қалдық берілсе — точканың складына оприходование.
	if(isset($_GET['cashbox_padd'])) {
      header('Content-Type: application/json; charset=utf-8');
      $oid = (int)@$_POST['oid'];
      if ($g = cart_guard($oid)) exit(json_encode(['ok' => false, 'error' => $g]));
      require_once "../config/padd.php";
      $r = padd::create($company, ['name' => @$_POST['name'], 'price' => @$_POST['price'], 'unit' => (string)@$_POST['unit'], 'catalog_id' => @$_POST['catalog_id'], 'barcode' => @$_POST['barcode']]);
      if (!$r['ok']) exit(json_encode($r, JSON_UNESCAPED_UNICODE));
      $qty = round((float)str_replace([',', ' '], ['.', ''], (string)@$_POST['qty']), 3);
      if ($qty > 0 && $qty <= 1000000) {
         $o = stk::row("select branch_id from retail_orders where id = ?", [$oid]);
         $wh = stk::wh_default($company, (int)@$o['branch_id'] ?: (int)$branch);
         if ($wh) stk::move($company, $wh, $r['id'], $qty, 'oprih', 0, null, null, (int)$user_id);
      }
      $p = stk::row("select unit from product where id = ?", [$r['id']]);
      exit(json_encode(['ok' => true, 'id' => $r['id'], 'barcode' => $r['barcode'], 'frac' => un::frac(@$p['unit']), 'u' => un::lbl(@$p['unit'])], JSON_UNESCAPED_UNICODE));
	}
	if(isset($_GET['cashbox_bcgen'])) { require_once "../config/padd.php"; exit(bc::gen($company)); }

	if(isset($_GET['cashbox_uni'])) {
      require_once "../config/perm.php";
      $oid = (int)@$_POST['oid'];
      if ($g = cart_guard($oid)) exit($g);
      $price = (int)round((float)str_replace([',', ' '], ['.', ''], (string)@$_POST['price']));
      if ($price <= 0 || $price > 100000000) exit('val');
      $name = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)@$_POST['name']))), 0, 80);
      if ($name === '') $name = 'Әмбебап тауар';
      $who = perm::check($company, $user_id, 'price', (string)@$_POST['pin']);
      if ($who !== true && !is_array($who)) exit($who);
      require_once "../config/padd.php";
      $pid = padd::uni($company, $name); // Windows касса (push.php) да осы функциямен
      if (!$pid) exit('none');
      stk::q("INSERT INTO `retail_orders_products` (`order_id`, `product_id`, `quantity`, `price`) VALUES (?, ?, 1, ?)", [$oid, $pid, $price]);
      order_log($oid, 'line_uni', '', $name.': '.$price.(is_array($who) ? ' · PIN: '.$who['name'] : ''));
      exit('yes');
	}

   // Жол санын өзгерту (нампад). Бұрын product_item_quantity жолы жоқ тауарда өзгермейтін
	if(isset($_GET['cashbox_qn'])) {
		$id = (int)@$_POST['id'];
		$qn = (int)@$_POST['qn'];
      if ($qn < 1 || $qn > 100000) exit('val'); // 0 не теріс сан болмайды
      if ($g = cart_guard_row($id)) exit($g);
      $r = fun::retailop($id);
      if (!$r) exit('none');
      if ((float)@$r['weight'] > 0) exit('kg');
      $upd = stk::q("UPDATE `retail_orders_products` SET `quantity` = ? WHERE `id` = ?", [$qn, $id]);
      exit($upd ? 'yes' : 'none');
	}

   // Себетті тазалау: ашық (төленбеген) себеттің барлық жолы өшеді
	if(isset($_GET['cashbox_clear'])) {
		$oid = (int)@$_POST['oid'];
      if ($g = cart_guard($oid)) exit($g);
      if ((int)@mysqli_fetch_assoc(db::query("select paid from retail_orders where id = '$oid'"))['paid'] == 1) exit('paid');
      $del = stk::q("DELETE FROM `retail_orders_products` WHERE `order_id` = ?", [$oid]);
      exit($del ? 'yes' : 'none');
	}

   // Опт: кг жолдың салмағын өзгерту (сомасы қайта есептеледі)
	if(isset($_GET['cashbox_kg'])) {
		$id = (int)@$_POST['id'];
      if ($g = cart_guard_row($id)) exit($g);
      $kg = round((float)str_replace(',', '.', (string)@$_POST['kg']), 3);
      if ($kg <= 0 || $kg > 100000) exit('kg');
      $r = fun::retailop($id);
      $p = $r ? product::product($r['product_id']) : null;
      if (!$p || !un::frac(@$p['unit']) || !(float)@$r['weight']) exit('none');
      ppt::use_order((int)$r['order_id']);
      $upd = db::query("UPDATE `retail_orders_products` SET `weight` = '$kg', `quantity` = 1, `price` = '".(int)round($kg * ppt::price($p))."' WHERE id = '$id'");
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
		$add = @strip_tags($_POST['add']);
		$type = @strip_tags($_POST['type']);
      // Смена ашылмаған болса жаңа сатылым сақталмайды (shift/lib.php: 005_shift_cash.sql жоқ базада тексерілмейді)
      if ($type != 'ubd') { require_once "../shift/lib.php"; if (shl::ok() && !shl::cur($company, $branch, $user_id)) exit('noshift'); }
      // Бір себет екі рет сақталмайды (жауап кешігіп қайта басылса не ескі бетте қалса): нөмір қайта берілмейді, тарих екі рет жазылмайды
      if ($type != 'ubd' && (int)@mysqli_fetch_assoc(db::query("select paid from retail_orders where id = '".(int)$id."' limit 1"))['paid'] == 1) exit('paid');
		$order_branch = @strip_tags($_POST['order_branch']);
		// Бір тапсырыс = бір точка (2026-12-05): екі точканың тағамы бір тапсырыста сақталмайды/төленбейді,
		// тапсырыстың точкасы тағамдардың точкасымен бірдей болуы керек
		$ob_list = bmenu::order_branches($id);
		if (count($ob_list) > 1) exit('branch_mix');
		if ($ob_list && (int)$order_branch && (int)$order_branch != $ob_list[0]) exit('branch_mix');
		$payment_method = @trim($_POST['payment_method']);
		// Белгісіз төлем түрі — қате (2026-12-09). bank = Перевод (036), transfer = Карта
		if ($payment_method !== '' && !in_array($payment_method, ['bank', 'transfer', 'qr', 'cash', 'mixed', 'unpaid'], true)) exit('pay_type');
		if ($payment_method == 'bank' && !paytp::bank_ok()) exit('pay_type');
		if ($payment_method == 'unpaid') { // баған ENUM болып, ішінде unpaid жоқ болса — жазбаймыз
			$pm_col = mysqli_fetch_assoc(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'payment_method'"));
			if (!$pm_col || (stripos($pm_col['Type'], 'enum') === 0 && stripos($pm_col['Type'], "'unpaid'") === false)) $payment_method = '';
		}
		$transfer = (int)@$_POST['transfer'];
		if (!paytp::bank_ok() && (int)@$_POST['bank'] > 0) exit('pay_type');
		$bank = paytp::bank_ok() ? (int)@$_POST['bank'] : 0;
		$prepay = (int)@$_POST['prepay'];
		$red = (int)@$_POST['red'];
		$prepay_method = @trim($_POST['prepay_method']);
		if (!in_array($prepay_method, ['bank', 'transfer', 'qr', 'cash', 'red', 'mix'], true)) $prepay_method = '';
		// 2026-12-01 (user): RED % енді тек жазылған предоплатаға қосылады (мыс. тағам 4 490 RED-пен, жеткізу басқа түрмен).
		// Касса предоплатаны (сома + үстеме), pay_red-ті (үстеме) және total-ды өзі есептеп жібереді — сервер толық сомаға мәжбүрлемейді.
		// Тек қате мәннен қорғаныс: предоплата жалпы сомадан аспайды.
		if ($prepay_method == 'red' && $prepay > (int)$total && (int)$total > 0) $prepay = (int)$total;
		// $ynd = @strip_tags($_POST['ynd']);

		$phone = @strip_tags($_POST['phone']);
      $phone2 = substr($phone, 1);

      // Қарызға сату (006_debt_return.sql): төленгені (cash/qr/transfer) pay_* бағандарына, қалғаны retail_orders.debt_sum-ға.
      // Тексерулердің бәрі тапсырыс өзгермей тұрып жасалады. Клиент (телефон) міндетті, жаңа клиентке аты міндетті.
      $debt_on = !empty($_POST['debt']); $dname = '';
      if ($debt_on) {
         require_once "../config/debt.php";
         if ($type == 'ubd' || !dbt::ok()) exit('debt_bad');
         if (!paytp::debt_on($company)) exit('debt_off'); // компанияда «Қарызға сату» өшірулі (036)
         if (!shl::csrf_ok()) exit('csrf');
         if ($prepay_method == 'red' || (int)$red > 0) exit('debt_red');
         $dph = preg_replace('/\D+/', '', (string)$phone);
         if (strlen($dph) == 11 && ($dph[0] == '8' || $dph[0] == '7')) $dph = substr($dph, 1);
         if (strlen($dph) != 10 || $dph[0] != '7') exit('no_client');
         $dname = mb_substr(trim(strip_tags((string)@$_POST['dname'])), 0, 100);
         $dcl = stk::row("select name from company_client where company_id = ? and phone = ?", [(int)$company, $dph]);
         if ($dname === '' && (!$dcl || trim((string)$dcl['name']) === '')) exit('need_name');
         $d_paid = (int)$qr + (int)$cash + $transfer + $bank;
         if ($d_paid < 0 || $d_paid > (int)$total) exit('sum');
         if ((int)$total - $d_paid < 1) exit('debt_bad');
      }

      // Төлем бөліктері (2026-12-09): браузерге сенбейміз — бөліктер жалпы сомаға тең болуы керек, payment_method-ты сервер өзі анықтайды
      // (cash / qr / transfer / mixed / debt; Windows кассадағыдай pay_cash, pay_qr, pay_transfer, debt_sum бағандары)
      $total = (int)$total; $qr = max(0, (int)$qr); $cash = max(0, (int)$cash); $transfer = max(0, $transfer); $bank = max(0, $bank);
      $pm_unpaid = $payment_method == 'unpaid';
      if ($total < 0) exit('sum');
      if (!$pm_unpaid && !$debt_on && $qr + $cash + $transfer + $bank != $total) exit('sum');
      // Админде өшірілген төлем түрі қабылданбайды (company.pay_off, 036)
      if (!$pm_unpaid && ($pe = paytp::check($company, ['bank' => $bank, 'qr' => $qr, 'transfer' => $transfer, 'cash' => $cash], $debt_on))) exit($pe);
      $pm_kind = function ($c, $q, $t, $b = 0) { return paytp::kind(['cash' => $c, 'qr' => $q, 'transfer' => $t, 'bank' => $b]); };
      if ($debt_on) $payment_method = 'debt';
      elseif (!$pm_unpaid) $payment_method = $pm_kind($cash, $qr, $transfer, $bank);
      // Қолма-қол: клиент берген сома (бос = дәл), сдача = алынды − қолма-қол бөлігі
      $recv = (int)@$_POST['received'];
      if ($cash <= 0 || $recv <= 0) $recv = $cash;
      if ($recv < $cash || $recv > $cash + 1000000) exit('recv');
      $has_recv = (bool)mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'pay_received'"));

      // Чекке қолмен жеңілдік (promo_id = -1): рұқсат «discount», жоқ болса басқа қызметкердің PIN-і. Тапсырыс өзгермей тұрып тексеріледі
      $rd = null;
      if (isset($_POST['promo']) && (int)@$_POST['promo_id'] == -1) {
         require_once "../config/promo.php"; require_once "../config/perm.php";
         if (!promo::on()) exit('sum');
         $rd_m = @$_POST['rd_mode'] === 'amt' ? 'amt' : 'pct';
         $rd_v = round((float)str_replace([',', ' '], ['.', ''], (string)@$_POST['rd_val']), 2);
         if ($rd_v <= 0 || ($rd_m == 'pct' && $rd_v > 100)) exit('rd_val');
         $rd_old = mysqli_fetch_assoc(db::query("select promo_id, promo_percent, promo_discount from retail_orders where id = '".(int)$id."'"));
         $rd_same = $type == 'ubd' && $rd_old && $rd_old['promo_id'] === null && (int)$rd_old['promo_discount'] > 0
            && ($rd_m == 'pct' ? (float)$rd_old['promo_percent'] == $rd_v : (float)$rd_old['promo_percent'] == 0); // өзгертуде бұрынғы жеңілдік
         $rd_who = $rd_same ? true : perm::check($company, $user_id, 'discount', (string)@$_POST['rd_pin']);
         if ($rd_who !== true && !is_array($rd_who)) exit($rd_who);
         $rd = ['m' => $rd_m, 'v' => $rd_v, 'who' => $rd_who];
      }

      $ins_dt = $datetime; $n_start = $start_cdate; $n_end = $end_cdate;
      // Нөмір: api/sync/push.php-мен бір құлып пен бір ереже (config/onum.php), құлып нөмірді жазғанша ұсталады
      require_once "../config/onum.php";
      $num_lock = false;
      if ($type != 'ubd') { $num_lock = onum::lock($company); if (!$num_lock) error_log('onum lock timeout, company '.$company); }
      $cashbox_number = onum::next_in($company, $order_branch, $n_start, $n_end, $id);
      // Чек коды (032, config/rcode.php): веб-касса — точканың касса нөмірі, рет сол күнгі осы касса бойынша. Бұрын берілген код өзгермейді
      require_once "../config/rcode.php";
      $rc_new = $type != 'ubd' ? rcode::next($company, rcode::web_no($company, $order_branch), $ins_dt) : null;
      $rc_sql = $rc_new ? "'".$rc_new."'" : 'NULL';
      $log_before = order_row($id); // тарих үшін: өзгеріске дейінгі күйі
      if ($type == 'ubd' && in_array((int)@$log_before['order_status'], [4, 5, 6, 10])) { echo 'locked'; exit(); } // жабық тапсырыс өзгертілмейді

      if ($type != 'ubd') {
         $upd = db::query("UPDATE `retail_orders` SET `number` = '$cashbox_number', `rcode` = ifnull(`rcode`, $rc_sql), `branch_id` = '$order_branch', `paid` = 1, `order_status` = 4, `total` = '$total', `ins_dt` = '$ins_dt', `upd_dt` = '$datetime' WHERE `id`='$id' and `paid` = 0");
         $num_aff = $upd ? mysqli_affected_rows(db::$connect) : 0;
         if ($num_lock) onum::unlock($company);
         // Екі сұраныс қатар келсе (екі рет басу): тек біреуі өтеді, екіншісі нөмір, тарих, чат хабарын қайталамайды
         if (!$upd || $num_aff < 1) exit('paid');
      } else {
         $upd = db::query("UPDATE `retail_orders` SET `paid` = 1, `total` = '$total', `ubd` = `ubd` + 1, `upd_dt` = '$datetime' WHERE `id`='$id'");
      }

      
      if ($qr) $upd = db::query("UPDATE `retail_orders` SET `pay_qr` = '$qr', `upd_dt` = '$datetime' WHERE `id`='$id'");
      else $upd = db::query("UPDATE `retail_orders` SET `pay_qr` = 0, `upd_dt` = '$datetime' WHERE `id`='$id'");
      
      // Дүкен: тапсырыс түрі әрқашан 2 (сату), жеткізу жоқ
      $upd = db::query("UPDATE `retail_orders` SET `order_type` = 2, `upd_dt` = '$datetime' WHERE `id`='$id'");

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



      if ($cash) $upd = db::query("UPDATE `retail_orders` SET `pay_cash` = '$cash', `upd_dt` = '$datetime' WHERE `id`='$id'");
      else $upd = db::query("UPDATE `retail_orders` SET `pay_cash` = 0, `upd_dt` = '$datetime' WHERE `id`='$id'");

      if ($phone) $upd = db::query("UPDATE `retail_orders` SET `phone` = '$phone2', `upd_dt` = '$datetime' WHERE `id`='$id'");
      if ($add) $upd = db::query("UPDATE `retail_orders` SET `additional` = '$add', `upd_dt` = '$datetime' WHERE `id`='$id'");
      
      // if ($ynd) $upd = db::query("UPDATE `retail_orders` SET `order_type` = 3, `upd_dt` = '$datetime' WHERE `id`='$id'");
      


      // Клиент: company_client кестесіне бірден қосу/жаңарту (нөмір 10 санға келтіріледі)
      $cl_ph = preg_replace('/\D+/', '', (string)$phone);
      if (strlen($cl_ph) == 11 && ($cl_ph[0] == '8' || $cl_ph[0] == '7')) $cl_ph = substr($cl_ph, 1);
      if (strlen($cl_ph) == 10 && $cl_ph[0] == '7' && mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_client'"))) {
         $cl_cmp = (int)$company;
         $cl = mysqli_fetch_assoc(db::query("select * from company_client where company_id = '$cl_cmp' and phone = '$cl_ph' limit 1"));
         $cl_e = function ($v) { return mysqli_real_escape_string(db::$connect, (string)$v); };
         if (!$cl) {
            db::query("INSERT IGNORE INTO `company_client` (`company_id`, `phone`, `first_dt`, `last_dt`, `ins_dt`)
               VALUES ('$cl_cmp', '$cl_ph', '$ins_dt', '$ins_dt', '$datetime')");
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
            if (!$cl['last_dt'] || $cl['last_dt'] < $ins_dt) $set[] = "`last_dt` = '$ins_dt'";
            db::query("UPDATE `company_client` SET ".implode(', ', $set)." WHERE `id` = '".(int)$cl['id']."'");
            if (mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'client_id'"))) {
               db::query("UPDATE `retail_orders` SET `client_id` = '".(int)$cl['id']."' WHERE `id` = '".(int)$id."'");
            }
            if ($debt_on && $dname !== '') stk::q("UPDATE `company_client` SET `name` = ? WHERE `id` = ?", [$dname, (int)$cl['id']]);
         }
      }

      // Акция (касса promo.js promo=1 жібергенде): жеңілдікті сервер тағам сомасынан қайта есептейді,
      // касса шегергенімен айырмасы болса жалпы сомаға түзетеді
      $pr_disc = 0; $pr_name = '';
      if (isset($_POST['promo'])) {
         require_once "../config/promo.php";
         if (promo::on()) {
            if ($rd) { // қолмен жеңілдік: тағам сомасынан % не ₸ (сомадан аспайды)
               $rd_food = promo::food_sum($id);
               $pr_disc = $rd['m'] == 'pct' ? promo::calc($rd_food, $rd['v']) : min($rd_food, (int)round($rd['v']));
               stk::q("update retail_orders set promo_id = NULL, promo_name = ?, promo_percent = ?, promo_discount = ? where id = ?", ['Жеңілдік', $rd['m'] == 'pct' ? (float)$rd['v'] : 0.0, $pr_disc, (int)$id]);
               order_log($id, 'receipt_disc', '', '−'.$pr_disc.($rd['m'] == 'pct' ? ' ('.promo::pct($rd['v']).'%)' : '').(is_array($rd['who']) ? ' · PIN: '.$rd['who']['name'] : ''));
            } else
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

      // Қарыз: акция/кэшбэктен кейінгі соңғы сомадан төленгенін шегереміз
      if ($debt_on) {
         $debt = max(0, (int)$total - (int)$qr - (int)$cash - $transfer - $bank);
         stk::q("UPDATE `retail_orders` SET `debt_sum` = ? WHERE `id` = ? AND `client_id` IS NOT NULL", [$debt, (int)$id]);
      }

      // Акция/кэшбэктен кейін сома өзгерсе (баланс жетпеді т.б.) — айырма ең үлкен бөлікке; соңғы бөліктер, сдача және төлем түрі жазылады
      if (!$debt_on && !$pm_unpaid) {
         $pm_d = (int)$total - ($cash + $qr + $transfer + $bank);
         if ($pm_d) {
            $pm_all = ['cash' => $cash, 'qr' => $qr, 'transfer' => $transfer, 'bank' => $bank]; arsort($pm_all);
            $pm_b = key($pm_all);
            $$pm_b = max(0, $$pm_b + $pm_d);
            $payment_method = $pm_kind($cash, $qr, $transfer, $bank);
            if ($recv < $cash) $recv = $cash;
         }
         if ($cash <= 0) $recv = 0;
         stk::q("UPDATE `retail_orders` SET `pay_cash` = ?, `pay_qr` = ?, `pay_transfer` = ?, `payment_method` = ? WHERE `id` = ?", [$cash, $qr, $transfer, $payment_method, (int)$id]);
      }
      if (paytp::bank_ok() && !$pm_unpaid) stk::q("UPDATE `retail_orders` SET `pay_bank` = ? WHERE `id` = ?", [$bank, (int)$id]);
      if ($has_recv) stk::q("UPDATE `retail_orders` SET `pay_received` = ?, `pay_change` = ? WHERE `id` = ?", [$debt_on ? $cash : $recv, $debt_on ? 0 : max(0, $recv - $cash), (int)$id]);

      // Тарих: жаңа тапсырыс не өзгертілген өрістер (ескі → жаңа), тағамдар тізімі
      if (order_log_on()) {
         $log_after = order_row($id);
         if ($type != 'ubd') {
            order_log($id, 'created', '', '#'.$cashbox_number);
            order_log($id, 'status', '', @$log_after['order_status']);
            if ($debt_on) order_log($id, 'debt', '', $debt);
         } else {
            foreach (['order_type','branch_id','phone','additional','total','pay_qr','pay_cash','pay_prepay','prepay_method','payment_method','pay_transfer','pay_bank','pay_red','promo_name','promo_discount','order_status'] as $lf) {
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
         $tg_sum = function ($v) { return number_format((int)$v, 0, '', ' ').' ₸'; };
         $pm_names = ['bank' => 'Аударым', 'transfer' => 'Карта', 'qr' => 'Kaspi QR', 'cash' => 'Қолма-қол', 'red' => 'RED', 'mix' => 'Аралас', 'mixed' => 'Аралас', 'debt' => 'Қарыз', 'unpaid' => 'Төленбеген'];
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

         $txt = "<b>Сатылым:</b> #".$tg(fun::onum_pfx($order_branch).$cashbox_number)."\n";
         $info = [
            'Точка'      => ($branch_d && $branch_cnt > 1) ? $branch_d['name'] : '',
            'Телефон'    => (strlen(preg_replace('/\D+/', '', (string)$phone)) > 4 ? $phone : ''),
            'Қосымша'    => $add,
         ];
         foreach ($info as $k => $v) if (trim((string)$v) !== '' && $v !== '0') $txt .= "<b>$k:</b> ".$tg($v)."\n";

         if ($items) $txt .= "\n<b>Тауарлар:</b>\n".$items;
         if ($lc_gift !== '') $txt .= "🎁 <b>Сыйлық:</b> ".$tg($lc_gift)."\n";

         $txt .= "\n";
         if ($items_sum) $txt .= "<b>Тауар сомасы:</b> ".$tg_sum($items_sum)."\n";
         if ($red) $txt .= "<b>RED:</b> ".$tg_sum($red)."\n";
         if ($pr_disc) $txt .= "<b>Акция (".$tg($pr_name)."):</b> −".$tg_sum($pr_disc)."\n";
         if (loyalty::$gift_discount) $txt .= "<b>Сыйлық жеңілдігі:</b> −".$tg_sum(loyalty::$gift_discount)."\n";
         if ($lc_cb) $txt .= "<b>Кэшбэкпен:</b> −".$tg_sum($lc_cb)."\n";
         $txt .= "<b>Жалпы:</b> ".$tg_sum($total)."\n";

         $pay = '';
         if ($prepay) $pay .= "<b>Предоплата:</b> ".$tg_sum($prepay).($prepay_method ? ' ('.$pm_names[$prepay_method].')' : '')."\n";
         if ((int)$bank) $pay .= "<b>Аударым:</b> ".$tg_sum($bank)."\n";
         if ((int)$transfer) $pay .= "<b>Карта:</b> ".$tg_sum($transfer)."\n";
         if ((int)$qr) $pay .= "<b>Kaspi QR:</b> ".$tg_sum($qr)."\n";
         if ((int)$cash) $pay .= "<b>Қолма-қол:</b> ".$tg_sum($cash)."\n";
         if (!$debt_on && $recv > (int)$cash) $pay .= "<b>Алынды:</b> ".$tg_sum($recv)." · <b>Сдача:</b> ".$tg_sum($recv - (int)$cash)."\n";
         if ($debt_on) $pay .= "<b>Қарыз:</b> ".$tg_sum($debt)."\n";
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




	if(isset($_GET['search_now'])) {
		$search = strip_tags($_POST['inp']);
      $search2 = substr($search, 1);
      $order = db::query("select * from retail_orders where ins_dt BETWEEN '$start_cdate' and '$end_cdate' and `phone` LIKE '%$search2%' limit 1");
      if (mysqli_num_rows($order)) echo 'yes';
      else echo 'none';
      exit();
	}



   
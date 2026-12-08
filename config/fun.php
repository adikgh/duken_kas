<? 

	class fun {
		
		function __construct() {}


		// retail_order
		public static function company($id) {
			$sql = db::query("select * from company where id = '$id'");
			return mysqli_fetch_array($sql);
		}

		public static function branch($id) {
			$sql = db::query("select * from company_branch where id = '".(int)$id."'");
			$b = mysqli_fetch_array($sql);
			if ($b) $b['code'] = self::onum_pfx($b['id']); // ортақ нөмірде (1) белгі көрсетілмейді
			return $b;
		}

		// Тапсырыс нөмірлеу (company.order_num_mode, 2026-12-05): 0 — әр точка бөлек, 1 — барлық точкаға ортақ нөмір.
		// 0-режимде точка белгісі (company_branch.code, мыс. «Y-») толтырылса нөмір алдында көрсетіледі; 1-режимде белгі жоқ.
		public static function onum_mode($cid) {
			static $c = [], $col = null;
			$cid = (int)$cid;
			if ($col === null) $col = (bool)mysqli_num_rows(db::query("SHOW COLUMNS FROM `company` LIKE 'order_num_mode'"));
			if (!$col) return -1;
			if (!isset($c[$cid])) $c[$cid] = (int)@mysqli_fetch_row(db::query("select order_num_mode from company where id = '$cid'"))[0];
			return $c[$cid];
		}
		// Нөмір алдындағы точка белгісі ('' — белгісіз)
		public static function onum_pfx($bid) {
			static $c = [];
			$bid = (int)$bid;
			if (!$bid) return '';
			if (!isset($c[$bid])) {
				$b = mysqli_fetch_assoc(db::query("select company_id, code from company_branch where id = '$bid'"));
				$m = $b ? self::onum_mode($b['company_id']) : 0;
				$c[$bid] = ($b && $m != 1) ? trim((string)$b['code']) : '';
			}
			return $c[$bid];
		}
		// Көрсетілетін нөмір: «J-12» не «12»
		public static function onum($o) {
			return self::onum_pfx(@$o['branch_id']).@$o['number'];
		}

		

		// retail_order
		public static function retailo($id) {
			$sql = db::query("select * from retail_orders where id = '$id'");
			return mysqli_fetch_array($sql);
		}
		public static function retailo_quantity($id) {
			$sql = db::query("select * from retail_orders_products where order_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + $res['quantity']; }
			return $q;
		}

		// Опт: кг тағам жолының салмағы мәтінмен («1,5 кг»), салмақ жоқ болса бос
		public static function kg($w) {
			$w = (float)$w;
			return $w > 0 ? rtrim(rtrim(number_format($w, 3, ',', ''), '0'), ',').' '.t::w('kg', 'кг') : '';
		}

		// retail_orders_products
		public static function retailop($id) {
			$sql = db::query("select * from retail_orders_products where id = '$id'");
			return mysqli_fetch_array($sql);
		}


		

		
		// retail_order
		public static function order_sts($id) {
			$sql = db::query("select * from retail_orders_status where id = '$id'");
			return mysqli_fetch_array($sql);
		}

		// retail_order
		public static function order_type($id) {
			$sql = db::query("select * from retail_orders_type where id = '$id'");
			return mysqli_fetch_array($sql);
		}



		// retail_order
		public static function retail_returns($id) {
			$sql = db::query("select * from retail_returns where id = '$id'");
			return mysqli_fetch_array($sql);
		}
		public static function retail_returns_total($id) {
			$sql = db::query("select * from retail_returns_products where return_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + ($res['quantity'] * $res['price']); }
			return $q;
		}
		public static function retail_returns_quantity($id) {
			$sql = db::query("select * from retail_returns_products where return_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + $res['quantity']; }
			return $q;
		}

		// retail_orders_products
		public static function retail_returnsp($id) {
			$sql = db::query("select * from retail_returns_products where id = '$id'");
			return mysqli_fetch_array($sql);
		}












		// 
		public static function report_сourier($id, $uid) {
			$sql = db::query("select * from report_сourier where report_id = '$id' and сourier_id = '$uid'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}






		// user
		public static function user($id) {
			$sql = db::query("select * from user where id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function user_phone($phone) {
			$sql = db::query("select * from user where phone = '$phone'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}

		// user management
		public static function user_staffw($id) {
			// 2026-12-08: архивтегі жол (мыс. біріктірілген компанияның ескі жолы) белсендісінен кейін
			// компания басқасына біріктірілсе (company.merged_into) — негізгі компания
			$sql = db::query("select * from company_staff where user_id = '".(int)$id."' order by archive = 1, id limit 1");
			if (!$sql || !mysqli_num_rows($sql)) return 0;
			$r = mysqli_fetch_array($sql);
			static $mcol = null;
			if ($mcol === null) $mcol = (bool)mysqli_num_rows(db::query("SHOW COLUMNS FROM `company` LIKE 'merged_into'"));
			if ($mcol && !empty($r['company_id']) && ($m = (int)@mysqli_fetch_row(db::query("select merged_into from company where id = '".(int)$r['company_id']."'"))[0])) $r['company_id'] = $m;
			return $r;
		}


		// user staff
		public static function user_staff($id) {
			$sql = db::query("select * from company_staff where id = '$id' limit 1");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function user_staff_name($id) {
			$sql = db::query("select * from company_staff where id = '$id'");
			return (mysqli_fetch_array($sql))['name_ru'];
		}
		public static function user_staff_positions($id) {
			$sql = db::query("select * from company_staff_positions where id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}

		// autor
		// public static function autor($id) {
		// 	$sql = db::query("select * from u_autor where id = '$id'");
		// 	return mysqli_fetch_array($sql);
		// }











		//  chat
		public static function chat($id) {
			$sql = db::query("select * from h_chat where user_id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat2($id) {
			$sql = db::query("select * from h_chat where id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat_txt_end($id) {
			$sql = db::query("select * from h_chat_item where chat_id = '$id' order by ins_dt desc limit 1");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat_view_sum() {
			$sql = db::query("select * from h_chat where view is null");
			return mysqli_num_rows($sql);
		}
		public static function chat_item_view_sum($id) {
			$sql = db::query("select * from h_chat_item where chat_id = '$id' and user_id is null and view is null");
			return mysqli_num_rows($sql);
		}
		public static function chat_view_sum2($id) {
			$sql = db::query("select * from h_chat where user_id = '$id'");
			if (mysqli_num_rows($sql)) {
				$chat_d = mysqli_fetch_array($sql); 
				$chat_id = $chat_d['id'];
				$chad_i = db::query("select * from h_chat_item where chat_id = '$chat_id' and user_id is not null and view is null");
				return mysqli_num_rows($chad_i);
			} else return 0;
		}




		






		







		// mall send
		public static function send_mail($mail, $txt) {
			$from = "info@aruacademy.kz";
			$subject = "Aru Academy";
			$headers = "From:" . $from. "\r\n";
			$headers .= "Content-type:text/html;charset=UTF-8";
		$mess = "<html>
							<head><title>$subject</title></head>
							<body>
								<div><b>$txt<b></div>
							</body>
						</html>";
			return mail($mail, $subject, $mess, $headers);
		}

















	}
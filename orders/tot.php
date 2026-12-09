<? // Тапсырыс қорытындысы және қайтару күйі. orders/index.php (карточка, тізім) және orders/info.php қосады.
	// Сома = тауар сомасы, Жеңілдік = сома − чек сомасы, Төленді = төлем түрлері, Қайтарылды = retail_return.total, Таза = Сома − Жеңілдік − Қайтарылды
	if (!function_exists('or_money')) {
		function or_money($v) { return number_format((int)$v, 0, '', ' ').' ₸'; }
		function or_tot(array $o, $items_sum, $ret) {
			$total = (int)$o['total']; $sum = max((int)$items_sum, $total); $pay = []; $paid = 0;
			foreach (['pay_bank' => 'Аударым', 'pay_qr' => 'Kaspi QR', 'pay_transfer' => 'Карта', 'pay_cash' => 'Қолма-қол', 'debt_sum' => 'Қарызға'] as $k => $n) {
				if ((int)@$o[$k] <= 0) continue;
				$pay[$n] = (int)$o[$k]; if ($k != 'debt_sum') $paid += (int)$o[$k];
			}
			return ['sum' => $sum, 'disc' => $sum - $total, 'paid' => $paid, 'pay' => $pay, 'ret' => (int)$ret, 'net' => $total - (int)$ret];
		}
		// 0 — қайтару жоқ, 1 — жартылай, 2 — толық (қайтару сомасы >= чек сомасы не барлық жол толық қайтарылған; саны бөлшек болуы мүмкін)
		function or_ret_state($rt, $total, $open_line) {
			if ((int)$rt <= 0) return 0;
			return ((int)$rt >= (int)$total || !$open_line) ? 2 : 1;
		}
		function or_ret_name($st) { return $st == 2 ? 'Қайтарылды' : ($st == 1 ? 'Жартылай қайтарылды' : ''); }
		// Қорытынды жолдары (карточка мен info.php үшін бірдей)
		function or_tot_html(array $t) {
			$r = function ($n, $v, $cls = '') { return '<div class="uc_uil2_trt'.($cls ? ' '.$cls : '').'"><div class="uc_uil2_trt1">'.$n.'</div><div class="uc_uil2_trt2"></div><div class="uc_uil2_trt3">'.$v.'</div></div>'; };
			$h = '<div class="uc_uil2_trc">'.$r('Сома', or_money($t['sum']));
			if ($t['disc'] > 0) $h .= $r('Жеңілдік', '−'.or_money($t['disc']));
			$h .= $r('Төленді', or_money($t['paid']));
			foreach ($t['pay'] as $n => $v) $h .= $r('· '.htmlspecialchars($n), or_money($v), 'or_sub');
			if ($t['ret'] > 0) $h .= $r('Қайтарылды', '−'.or_money($t['ret']));
			return $h.'</div><div class="uc_uil2_trb"><div class="uc_uil2_trt1">Таза</div><div class="uc_uil2_trt2"></div><div class="uc_uil2_trt3">'.or_money($t['net']).'</div></div>';
		}
	}

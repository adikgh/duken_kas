<? // Тапсырыс қорытындысы және қайтару күйі. orders/index.php (карточка, тізім) және orders/info.php қосады.
	// Сома = тауар сомасы, Жеңілдік = сома − чек сомасы, Төленді = төлем түрлері, Қайтарылды = retail_return.total, Таза = Сома − Жеңілдік − Қайтарылды
	if (!function_exists('or_money')) {
		function or_money($v) { return number_format((int)$v, 0, '', ' ').' ₸'; }
		function or_tot(array $o, $items_sum, $ret) {
			$total = (int)$o['total']; $sum = max((int)$items_sum, $total); $pay = []; $paid = 0;
			foreach (['pay_cash' => t::w('Cash', 'Қолма-қол'), 'pay_qr' => 'Kaspi QR', 'pay_transfer' => t::w('Card / transfer', 'Карта / аударым'), 'debt_sum' => t::w('On credit', 'Қарызға')] as $k => $n) {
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
		function or_ret_name($st) { return $st == 2 ? t::w('i:Returned', 'Қайтарылды') : ($st == 1 ? t::w('Partially returned', 'Жартылай қайтарылды') : ''); }
		// Қорытынды жолдары (карточка мен info.php үшін бірдей)
		function or_tot_html(array $t) {
			$r = function ($n, $v, $cls = '') { return '<div class="uc_uil2_trt'.($cls ? ' '.$cls : '').'"><div class="uc_uil2_trt1">'.$n.'</div><div class="uc_uil2_trt2"></div><div class="uc_uil2_trt3">'.$v.'</div></div>'; };
			$h = '<div class="uc_uil2_trc">'.$r(t::h('Amount', 'Сома'), or_money($t['sum']));
			if ($t['disc'] > 0) $h .= $r(t::h('Discount', 'Жеңілдік'), '−'.or_money($t['disc']));
			$h .= $r(t::h('Paid', 'Төленді'), or_money($t['paid']));
			foreach ($t['pay'] as $n => $v) $h .= $r('· '.htmlspecialchars($n), or_money($v), 'or_sub');
			if ($t['ret'] > 0) $h .= $r(t::h('i:Returned', 'Қайтарылды'), '−'.or_money($t['ret']));
			return $h.'</div><div class="uc_uil2_trb"><div class="uc_uil2_trt1">'.t::h('Net amount', 'Таза').'</div><div class="uc_uil2_trt2"></div><div class="uc_uil2_trt3">'.or_money($t['net']).'</div></div>';
		}
	}

<? include "../config/core.php";

	if (!$user_id) { echo 'none'; exit(); }
	include __DIR__.'/lib.php';

	// Смена ашу / ақша енгізу-алу / жабу (005_shift_cash.sql бар болса). Жауап — JSON, барлығы POST + csrf.
	// Кесте жоқ болса төмендегі ескі «close» (жасырын смена) жұмыс істейді.
	if (shl::ok() && (isset($_GET['open']) || isset($_GET['cash']) || isset($_GET['close']))) {
		header('Content-Type: application/json; charset=utf-8');
		$out = function ($ok, $d = []) { exit(json_encode(array_merge(['ok' => $ok], $d), JSON_UNESCAPED_UNICODE)); };
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(false, ['msg' => 'POST']);
		if (!shl::csrf_ok()) $out(false, ['msg' => t::w('Refresh the page and try again', 'Бетті жаңартып, қайта көріңіз'), 'code' => 'csrf']);
		require_once __DIR__.'/../config/inp.php';
		$num = function ($v, $max = 100000000) { return inp::int($v, $max); }; // тек сан (бос орын рұқсат); әріп болса null → қате
		$lock = function ($k) { stk::q("select get_lock(?, 5)", [$k]); };
		$unlock = function ($k) { stk::q("select release_lock(?)", [$k]); };

		try {
			// ---- ашу ----
			if (isset($_GET['open'])) {
				$amt = $num(@$_POST['amount']);
				if ($amt === null) $out(false, ['msg' => t::w('Enter opening cash (can be 0)', 'Бастапқы ақшаны жазыңыз (0 болуы мүмкін)')]);
				$lk = "shift_open_{$company}_{$branch}_{$user_id}"; $lock($lk);
				$cur = shl::cur($company, $branch, $user_id);
				if ($cur) { $unlock($lk); $out(true, ['id' => (int)$cur['id'], 'exists' => true]); }
				$no = (int)stk::row("select count(*) c from retail_shifts where company_id = ? and branch_id = ?", [(int)$company, (int)$branch])['c'] + 1;
				stk::q("insert into retail_shifts (number, user_id, company_id, branch_id, point_sale_id, status, opening_cash, ins_dt, upd_dt, close_dt) values (?, ?, ?, ?, ?, 'open', ?, ?, ?, null)",
					[$no, (int)$user_id, (int)$company, (int)$branch, (int)$branch, $amt, $datetime, $datetime]);
				$id = stk::id(); $unlock($lk);
				$out($id > 0, ['id' => $id, 'msg' => $id > 0 ? '' : t::w('Error', 'Қате шықты')]);
			}

			$cur = shl::cur($company, $branch, $user_id);
			if (!$cur) $out(false, ['msg' => t::w('Shift is closed', 'Смена ашылмаған'), 'code' => 'noshift']);

			// ---- ақша енгізу / алу ----
			if (isset($_GET['cash'])) {
				$type = (string)@$_POST['type'];
				if (!in_array($type, ['in', 'out'], true)) $out(false, ['msg' => t::w('Wrong type', 'Түрі қате')]);
				$cat = (string)@$_POST['category'];
				if (!in_array($cat, shl::CATS, true)) $out(false, ['msg' => t::w('Choose a category', 'Санатты таңдаңыз')]);
				$amt = $num(@$_POST['amount']);
				if (!$amt) $out(false, ['msg' => t::w('Enter amount', 'Соманы жазыңыз')]);
				$com = mb_substr(trim(strip_tags((string)@$_POST['comment'])), 0, 255);
				// Алынатын сома кассадағы болуы тиіс қолма-қолдан көп: бұғаттамаймыз, ескертеміз — confirm=1 келсе ғана қабылданады
				if ($type === 'out' && (string)@$_POST['confirm'] !== '1') {
					$sn = shl::snap($cur, $datetime);
					if ($amt > (int)$sn['expected']) $out(false, ['warn' => true, 'expected' => (int)$sn['expected'], 'amount' => (int)$amt,
						'msg' => sprintf(t::w('Cash out over expected confirm', 'Кассада болуы тиіс: %s, ал %s алғыңыз келеді. Растайсыз ба?'), shl::money($sn['expected']), shl::money($amt))]);
				}
				stk::q("insert into retail_shift_cash (shift_id, company_id, branch_id, user_id, type, category, amount, comment, ins_dt) values (?, ?, ?, ?, ?, ?, ?, ?, ?)",
					[(int)$cur['id'], (int)$company, (int)$branch, (int)$user_id, $type, $cat, $amt, $com, $datetime]);
				$out(true, ['id' => stk::id()]);
			}

			// ---- жабу ----
			$counted = $num(@$_POST['counted']);
			if ($counted === null) $out(false, ['msg' => t::w('Enter counted cash', 'Санап тапсырылған ақшаны жазыңыз')]);
			$den = []; // купюра санауышы (міндетті емес): номинал => саны
			$dj = json_decode((string)@$_POST['denoms'], true);
			if (is_array($dj)) foreach (shl::DENOMS as $d) if (!empty($dj[$d])) $den[$d] = max(0, min(1000000, (int)$dj[$d]));
			$comment = mb_substr(trim(strip_tags((string)@$_POST['comment'])), 0, 500);

			$s = shl::snap($cur, $datetime);
			$diff = $counted - $s['expected'];

			$lk = "shift_z_{$company}_{$branch}"; $lock($lk);
			$z = (int)stk::row("select ifnull(max(z_number), 0) m from retail_shifts where company_id = ? and branch_id = ?", [(int)$company, (int)$branch])['m'] + 1;
			$st = mysqli_prepare(db::$connect, "update retail_shifts set status = 'closed', close_dt = ?, upd_dt = ?, totol = ?, orders_cnt = ?, pay_cash = ?, pay_qr = ?, pay_transfer = ?,
				cash_in = ?, cash_out = ?, cash_ret = ?, expected_cash = ?, counted_cash = ?, diff = ?, z_number = ?, denoms = ?, comment = ? where id = ? and status = 'open'");
			$dj = $den ? json_encode($den) : null;
			mysqli_stmt_bind_param($st, 'ssiiiiiiiiiiiissi', $datetime, $datetime, $s['my'], $s['cnt'], $s['cash'], $s['qr'], $s['transfer'],
				$s['in'], $s['out'], $s['cash_ret'], $s['expected'], $counted, $diff, $z, $dj, $comment, $cur['id']);
			mysqli_stmt_execute($st);
			$done = mysqli_stmt_affected_rows($st) > 0; // екі сұраныс қатар келсе, тек біреуі жабады
			$unlock($lk);
			if (!$done) $out(false, ['msg' => t::w('Shift already closed', 'Смена жабылған')]);
			echo json_encode(['ok' => true, 'id' => (int)$cur['id'], 'z' => $z, 'diff' => $diff, 'expected' => $s['expected']], JSON_UNESCAPED_UNICODE);

			// Telegram: смена есебі есеп тобына. Жауап алдымен кетеді, Telegram кідіртпейді.
			if (session_status() == PHP_SESSION_ACTIVE) session_write_close();
			if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
			include_once "../config/tg_report.php";
			tg_report_send($company, shift_tg_text($s, $company, $branch, $z, $user['name'] ?? '', $cur['ins_dt'], $datetime, $comment,
				['opening' => $s['opening'], 'in' => $s['in'], 'out' => $s['out'], 'expected' => $s['expected'], 'counted' => $counted, 'diff' => $diff]));
		} catch (Throwable $e) {
			error_log('shift: '.$e->getMessage());
			$out(false, ['msg' => t::w('Error', 'Қате шықты')]);
		}
		exit();
	}

	// Сменді жабу (ескі, жасырын смена): кассирдің өз қабылдаған ақшасын есептеп, retail_shifts-ке жазамыз
	if (isset($_GET['close'])) {
		if (!mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_shifts` LIKE 'company_id'"))) { echo 'nocol'; exit(); }
		$start = @$_POST['start']; $end = @$_POST['end'];
		$re = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
		if (!preg_match($re, $start) || !preg_match($re, $end)) { echo 'bad'; exit(); }
		$comment = mysqli_real_escape_string(db::$connect, trim(strip_tags(@$_POST['comment'])));

		$s = shift_calc($company, $branch, $user_id, $start, $end);

		$number = (int)mysqli_fetch_assoc(db::query("select count(*) c from retail_shifts where company_id = '$company' and branch_id = '$branch'"))['c'] + 1;
		$ins = db::query("INSERT INTO `retail_shifts` (`number`, `user_id`, `company_id`, `branch_id`, `point_sale_id`, `totol`, `orders_cnt`, `pay_cash`, `pay_qr`, `pay_transfer`, `pay_red`, `pay_delivery`, `comment`, `ins_dt`, `close_dt`, `upd_dt`)
			VALUES ('$number', '$user_id', '$company', '$branch', '$branch', '".(int)$s['my']."', '".(int)$s['cnt']."', '".(int)$s['cash']."', '".(int)$s['qr']."', '".(int)$s['transfer']."', 0, 0, '$comment', '$start', '$end', '$datetime')");
		echo $ins ? 'yes' : 'none';

		// Telegram: смена есебі есеп тобына. Жауап алдымен кетеді, Telegram кідіртпейді.
		if ($ins) {
			if (session_status() == PHP_SESSION_ACTIVE) session_write_close();
			if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
			include_once "../config/tg_report.php";
			tg_report_send($company, shift_tg_text($s, $company, $branch, $number, $user['name'] ?? '', $start, $end, @$_POST['comment']));
		}
		exit();
	}

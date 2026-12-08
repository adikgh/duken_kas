<?
// Тапсырыс нөмірін беру: веб-касса (cashbox/get.php) мен api/sync/push.php БІР ережемен, БІР құлыппен (екі касса бірдей нөмір бермейді).
// Нөмір = жұмыс күнінің (06:00-ден келесі 06:00-ге дейін) ең үлкені + 1. Ортақ режимде (company.order_num_mode = 1) — компанияның барлық точкасы бір ретпен, әйтпесе точка бойынша.
// Құлып компания бойынша: lock() → next() → нөмірді жазу (COMMIT) → unlock(). Тек құлып ішінде жазылған нөмір басқаға көрінеді.
class onum {
	public static function mode($company) {
		static $c = [];
		$company = (int)$company;
		if (!isset($c[$company])) {
			try { $r = stk::row("select order_num_mode m from company where id = ?", [$company]); $c[$company] = (int)@$r['m']; }
			catch (Throwable $e) { $c[$company] = 0; }
		}
		return $c[$company];
	}
	// Жұмыс күнінің шегі: [бастауы, соңы) — $dt уақыты қай күнге түседі
	public static function day($dt = null) {
		$t = $dt ? strtotime((string)$dt) : false;
		if (!$t) $t = time();
		$s = date('Y-m-d 06:00:00', $t - 6 * 3600);
		return [$s, date('Y-m-d 06:00:00', strtotime($s.' +1 day'))];
	}
	public static function lock($company) {
		try { $r = stk::row("select get_lock(?, 10) l", ['onum_'.(int)$company]); return (int)@$r['l'] === 1; }
		catch (Throwable $e) { return false; }
	}
	public static function unlock($company) {
		try { stk::q("select release_lock(?)", ['onum_'.(int)$company]); } catch (Throwable $e) {}
	}
	// Келесі бос нөмір ($s..$e терезесінде). $skip — осы заказдың өзі саналмайды
	public static function next_in($company, $branch, $s, $e, $skip = 0) {
		$sql = "select ifnull(max(number), 0) m from retail_orders where company_id = ? and ins_dt >= ? and ins_dt < ?";
		$p = [(int)$company, $s, $e];
		if (self::mode($company) != 1) { $sql .= " and branch_id = ?"; $p[] = (int)$branch; }
		if ($skip) { $sql .= " and id <> ?"; $p[] = (int)$skip; }
		return (int)stk::row($sql, $p)['m'] + 1;
	}
	public static function next($company, $branch, $dt = null, $skip = 0) {
		[$s, $e] = self::day($dt);
		return self::next_in($company, $branch, $s, $e, $skip);
	}
}

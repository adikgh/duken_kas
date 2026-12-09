<?php
	// Кассадан тауар қосу (2026-12-09, иесі: «кассадан тауар қосылсын, бірақ өшірілмесін»).
	// Веб-касса (cashbox/get.php?cashbox_padd) мен Windows касса (api/sync/product_add.php) осы функцияны қолданады.
	// Кез келген касса рөлі қоса алады (PIN жоқ). Кассадан тауар ӨШІРУ жоқ — ондай функция да, endpoint да жасалмайды.
	// Еркін баға (әмбебап) тауары да осында: padd::uni() — product.arh = 2, складта есепке алынбайды.
	require_once __DIR__.'/barcode.php';
	require_once __DIR__.'/unit.php';

	class padd {
		public static function name($s) { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, 120); }

		// Еркін баға тауары: атауы бойынша табылады не жасалады (арх = 2). Қайтарады: product id
		public static function uni($cmp, $name) {
			$name = mb_substr(self::name($name), 0, 80);
			if ($name === '') $name = 'Әмбебап тауар';
			$p = stk::row("select id from product where company_id = ? and arh = 2 and name_kz = ? limit 1", [(int)$cmp, $name]);
			if ($p) return (int)$p['id'];
			stk::q("insert into product (company_id, name_kz, name_ru, price, arh, sale, sale_online) values (?, ?, ?, '0', 2, 0, 0)", [(int)$cmp, $name, $name]);
			return (int)stk::id();
		}

		// Жаңа тауар. $d: name, price, unit, catalog_id, barcode?, opt_price?, branch_id?
		// Қайтарады: ['ok' => true, 'id', 'barcode'] не ['ok' => false, 'error' => name|price|unit|catalog|barcode|dup_barcode|db, 'product_id'?, 'product_name'?]
		public static function create($cmp, array $d) {
			$cmp = (int)$cmp;
			$name = self::name(@$d['name']);
			if (mb_strlen($name) < 2) return ['ok' => false, 'error' => 'name'];
			$price = (int)round((float)str_replace([',', ' '], ['.', ''], (string)@$d['price']));
			if ($price <= 0 || $price > 100000000) return ['ok' => false, 'error' => 'price'];
			$unit = un::parse((string)@$d['unit']);
			if ((string)@$d['unit'] === '') $unit = '';
			if ($unit === null) return ['ok' => false, 'error' => 'unit'];
			$cat = (int)@$d['catalog_id'];
			if (!$cat || !stk::row("select id from product_catalog where id = ? and company_id = ? and ifnull(arh, 0) = 0", [$cat, $cmp])) return ['ok' => false, 'error' => 'catalog'];
			$opt = isset($d['opt_price']) && $d['opt_price'] !== '' && $d['opt_price'] !== null ? (int)round((float)$d['opt_price']) : null;
			if ($opt !== null && ($opt < 0 || $opt > 100000000)) return ['ok' => false, 'error' => 'price'];
			$bc = trim((string)@$d['barcode']);
			if ($bc !== '') {
				$bc = bc::clean($bc);
				if ($bc === '') return ['ok' => false, 'error' => 'barcode'];
				$own = bc::owner($cmp, $bc);
				if ($own) return ['ok' => false, 'error' => 'dup_barcode', 'product_id' => $own['product_id'], 'product_name' => $own['name']];
			} else $bc = bc::gen($cmp);
			$br = (int)@$d['branch_id'];
			stk::q("insert into product (company_id, catalog_id, name_kz, name_ru, price, opt_price, unit, sale, sale_online, arh, branch_id, upd_dt) values (?, ?, ?, ?, ?, ?, ?, 1, 1, 0, ?, now())",
				[$cmp, $cat, $name, $name, $price, $opt, un::db($unit), null]);
			$pid = (int)stk::id();
			if (!$pid) return ['ok' => false, 'error' => 'db'];
			if ($bc !== '') {
				$r = bc::add($cmp, $pid, $bc);
				if (!$r['ok']) { stk::q("delete from product where id = ? and company_id = ?", [$pid, $cmp]); $o = bc::owner($cmp, $bc); return ['ok' => false, 'error' => 'dup_barcode', 'product_id' => $o ? $o['product_id'] : null, 'product_name' => $o ? $o['name'] : null]; }
			}
			return ['ok' => true, 'id' => $pid, 'barcode' => $bc];
		}

		// api/sync/catalog.php products[] пішімімен бірдей
		public static function out($pid) {
			$r = stk::row("select id, catalog_id, name_kz, name_ru, price, cost_price, unit, article, ".(bc::has_plu() ? 'plu' : 'NULL plu').", change_price, sale, arh, number, img, is_set, upd_dt from product where id = ?", [(int)$pid]);
			if (!$r) return null;
			return ['id' => (int)$r['id'], 'catalog_id' => $r['catalog_id'] === null ? null : (int)$r['catalog_id'],
				'name_kz' => $r['name_kz'], 'name_ru' => $r['name_ru'], 'price' => (int)round((float)$r['price']), 'cost_price' => (int)round((float)$r['cost_price']),
				'unit' => $r['unit'], 'unit_name' => un::lbl($r['unit']), 'frac' => un::frac($r['unit']) ? 1 : 0, 'article' => $r['article'], 'plu' => $r['plu'] === null ? null : (int)$r['plu'], 'change_price' => (int)$r['change_price'], 'sale' => (int)$r['sale'], 'arh' => (int)$r['arh'],
				'number' => $r['number'] === null ? null : (int)$r['number'], 'img' => $r['img'], 'is_set' => $r['is_set'] === null ? null : (int)$r['is_set'], 'upd_dt' => $r['upd_dt']];
		}
	}

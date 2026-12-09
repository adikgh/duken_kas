<?php
// Өлшем бірліктері (2026-12-09). product.unit: NULL/'' = дана, қалғаны төмендегі код.
// frac = бөлшекпен сатылады (кассада мөлшері сұралады, жолда retail_orders_products.weight = мөлшер, баға 1 бірлікке).
// Бүтін бірліктер (г, мл, қаптама, бөтелке, пачка) дана сияқты сатылады, тек атауы басқа.
// Бұл файл adm мен pos-та бірдей.

if (!class_exists('un', false)) {

class un {
	// код => [қысқа атауы, толық атауы, frac, импорттағы басқа жазылулары]
	const LIST = [
		'' => ['дана', 'Дана (шт)', false, ['шт', 'штук', 'штука', 'штуки', 'dana', 'pcs', 'pc', 'ед', 'единица']],
		'kg' => ['кг', 'Килограмм', true, ['кг', 'килограмм', 'килограм', 'салмақ', 'вес', 'весовой']],
		'g' => ['г', 'Грамм', false, ['гр', 'грамм', 'грам', 'gr']],
		'l' => ['л', 'Литр', true, ['литр', 'литров', 'liter']],
		'ml' => ['мл', 'Миллилитр', false, ['миллилитр']],
		'm' => ['м', 'Метр', true, ['метр', 'метров', 'meter']],
		'pack' => ['қаптама', 'Қаптама (упаковка)', false, ['уп', 'упак', 'упаковка', 'қап']],
		'btl' => ['бөтелке', 'Бөтелке', false, ['бут', 'бутылка', 'бөт']],
		'pch' => ['пачка', 'Пачка', false, ['пач', 'қорап']],
	];

	// Базадағы мән → код (ескі «кг», 'pc' т.б. қоса)
	public static function code($u) {
		$u = mb_strtolower(trim((string)$u));
		if ($u === '' || $u === 'pc') return '';
		if (isset(self::LIST[$u])) return $u;
		foreach (self::LIST as $c => $r) if ($r[0] === $u || in_array($u, $r[3], true)) return $c;
		return '';
	}
	// Қолданушы жазған мәтін → код не null (танылмады)
	public static function parse($s) {
		$s = mb_strtolower(trim((string)$s, " .\t"));
		if ($s === '') return null;
		if (isset(self::LIST[$s])) return $s;
		foreach (self::LIST as $c => $r) if ($r[0] === $s || in_array($s, $r[3], true)) return $c;
		return null;
	}
	public static function db($code) { $c = self::code($code); return $c === '' ? null : $c; } // базаға жазылатын мән
	public static function lbl($u) { $c = self::code($u); $l = self::LIST[$c][0]; return class_exists('t', false) ? t::w('unit:'.($c === '' ? 'pcs' : $c), $l) : $l; } // экранда/чекте — интерфейс тілімен
	public static function name($u) { return self::LIST[self::code($u)][1]; }
	public static function frac($u) { return self::LIST[self::code($u)][2]; }
	// Мөлшер мәтінмен: «1,5 л»
	public static function qty($v, $u) { return rtrim(rtrim(number_format((float)$v, 3, ',', ''), '0'), ',').' '.self::lbl($u); }
	// Бөлшекпен сатылатын кодтар (SQL IN үшін)
	public static function frac_codes() { return array_keys(array_filter(self::LIST, fn($r) => $r[2])); }
}

}

<?php
	// Жаңа касса (kassa-win) үшін клиентті телефон бойынша іздеу (тек онлайн): аты, кэшбэк балансы, ашық қарызы.
	// {"phone": "87001234567"} → {"client": {...}} не {"client": null}. Телефон — соңғы 10 сан.
	// Клиенттер базасы кассаға тартылмайды (user 2026-11-24), сондықтан тізім (since) жоқ, бір құрылғыдан
	// 10 минутта 60 іздеуден көп болмайды (базаны түгел жинап алмау үшін).
	require __DIR__.'/lib.php';
	require_once __DIR__.'/../../config/stock.php';
	require_once __DIR__.'/../../config/debt.php';

	const CLIENT_RATE = [60, 600];

	$dev = device();
	$company = (int)$dev['company_id'];
	$b = body();
	$phone = substr(preg_replace('/\D/', '', (string)@$b['phone']), -10);
	if (strlen($phone) != 10) fail('bad_input');
	rate_limit('client_'.(int)$dev['id'], CLIENT_RATE[0], CLIENT_RATE[1]);

	$c = table_exists('company_client') ? stk::row("SELECT id, name, phone, cashback_balance, archive FROM company_client WHERE company_id = ? AND phone = ? ORDER BY archive, id LIMIT 1", [$company, $phone]) : null;
	if (!$c) out(['ok' => true, 'client' => null]);

	// Қарыз: компания бойынша (барлық точка), қарызға сатылған заказдардың қалдығы (dbt::rows: debt_sum − өтеу − қайтарумен жабылғаны)
	out(['ok' => true, 'client' => ['id' => (int)$c['id'], 'name' => $c['name'], 'phone' => $c['phone'],
		'cashback' => (int)$c['cashback_balance'], 'debt' => dbt::client_rest($company, (int)$c['id']), 'archive' => (int)$c['archive']]]);

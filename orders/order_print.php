<? include "../config/core.php";

    // Басу саны: бірінші (негізгі) чекте белгі жоқ, қайта басқанда «РАСПЕЧАТАНО · 2», 3, 4...
    // Басу саны retail_orders.print бағанында
    $print = 0;

    // ?last=1 — осы кассирдің соңғы төленген чегі (кассадағы «Соңғы чек» батырмасы)
    if (@$_GET['last'] && $user_id) {
        $lo_off = mysqli_num_rows(db::query("SHOW COLUMNS FROM `retail_orders` LIKE 'offline_uuid'")) ? ' and offline_uuid is null' : ''; // Windows касса чектері емес
        $lo = stk::row("select id from retail_orders where company_id = ? and user_id = ? and paid = 1 and number is not null$lo_off order by upd_dt desc, id desc limit 1", [(int)$company, (int)$user_id]);
        $_GET['orderID'] = $lo ? (int)$lo['id'] : 0;
        if (!$lo) { echo '<p style="font-family:sans-serif;padding:20px">'.t::w('No receipts yet', 'Әлі чек жоқ').'</p>'; exit(); }
    }
    if (@$_GET['orderID']) {
        $orderID = (int)$_GET['orderID'];

        // кірген қызметкерге тек өз компаниясының тапсырысы (2026-12-09)
        $cashbox = db::query("select * from retail_orders where id = '$orderID'".($user_id ? " and company_id = '".(int)$company."'" : ''));
        if (mysqli_num_rows($cashbox)) {
            $cashbox_d = mysqli_fetch_assoc($cashbox);
            $upd = db::query("UPDATE `retail_orders` SET `print` = `print` + 1 WHERE `id`='$orderID'");
            $print = (int)$cashbox_d['print'] + 1; // осы басудың реті (1 = негізгі чек)

            $branch_d = fun::branch($cashbox_d['branch_id']);

            // Лоялдық: кэшбэкпен төленгені, сыйлық, осы тапсырыстан түсетін кэшбэк және баланс
            require_once "../config/loyalty.php";
            $lc_p = null;
            if (loyalty::on() && loyalty::any($cashbox_d['company_id'])) {
                $lc_cfg = loyalty::cfg($cashbox_d['company_id']);
                $lc_cl = $cashbox_d['client_id'] ? mysqli_fetch_assoc(db::query("select cashback_balance from company_client where id = '".(int)$cashbox_d['client_id']."'")) : null;
                $lc_p = [
                    'paid' => (int)@$cashbox_d['pay_cashback'],
                    'gift' => trim((string)@$cashbox_d['gift_name']),
                    'disc' => (int)@$cashbox_d['gift_discount'],
                    'earn' => $lc_cl && $lc_cfg['cashback'] ? ((int)$cashbox_d['cashback_sum'] ?: loyalty::earn_preview($cashbox_d['company_id'], $cashbox_d['id'], @$cashbox_d['pay_cashback'], @$cashbox_d['gift_discount'])) : 0,
                    'bal' => $lc_cl && $lc_cfg['cashback'] ? (int)$lc_cl['cashback_balance'] : null,
                ];
            }
        }
    }

    // Акция (config/promo.php): тапсырыстағы жеңілдік
    require_once "../config/promo.php";
    $promo_of = function ($o) { return promo::on() ? promo::of($o) : null; };

    // Чек баптауы: админдегі «Чек» беті (company_receipt). Жоқ болса бұрынғы чек.
    require_once "../config/receipt.php";
    require_once "../config/rcode.php"; require_once "../config/barcode.php";
    $rc_code = (string)@$cashbox_d['rcode']; $rc_short = rcode::short($rc_code); // чек коды (032): үлкен «№ 07-0042», төменде Code128
    $rc = receipt::get(@$cashbox_d['company_id'], (int)@$cashbox_d['branch_id']); // 2+ точка: тапсырыс точкасының чегі
    foreach (['l_name' => ['Receipt item name', 'Атауы'], 'l_qty' => ['Receipt qty', 'Саны'], 'l_sum' => ['Receipt sum', 'Сомасы'], 'l_total' => ['Receipt TOTAL', 'ЖАЛПЫ'], 'l_topay' => ['Receipt TO PAY', 'ТӨЛЕУГЕ'], 'l_client' => ['Receipt client', 'Клиент'], 'l_ph' => ['Receipt phone', 'Нөмір']] as $rk => $rw) if ((string)$rc[$rk] === (string)receipt::defaults()[$rk]) $rc[$rk] = t::wl($rc['item_lang'], $rw[0], $rw[1]); // әдепкі жазулар — чек тілімен (kz/ru)
    $on = function ($k) use ($rc) { return !empty($rc[$k]); };
    $L = function ($k) use ($rc) { return htmlspecialchars((string)$rc[$k]); };

    // Чек ені: баптаудан, болмаса филиалдан (print_width: 80 немесе 58). Тексеру үшін ?w=58
    // Тақырып: баптаудан, болмаса филиалдың print_title, болмаса Berik Duken
    $pw = (int)(@$_GET['w'] ?: ($rc['width'] ?: @$branch_d['print_width']));
    $ptitle = trim((string)$rc['rtitle']) ?: (trim((string)@$branch_d['print_title']) ?: 'Berik Duken');
    if ($pw != 58) $pw = 80;

    $number = 1;

    // Тағамдар
    $items = [];
    if (@$cashbox_d) {
        $cashboxp = db::query("select * from retail_orders_products where order_id = '".(int)$cashbox_d['id']."' order by ins_dt asc");
        while ($sel_d = mysqli_fetch_assoc($cashboxp)) {
            $product = product::product($sel_d['product_id']);
            $sel_d['punit'] = @$product['unit'];
            $sel_d['pname'] = ($rc['item_lang'] == 'kz' && trim((string)@$product['name_kz']) !== '') ? $product['name_kz'] : @$product['name_ru'];
            $items[] = $sel_d;
        }
    }

    // Басу белгісі: негізгі чекте жоқ, қайта басқанда «РАСПЕЧАТАНО · N»
    $status_h = '';
    if (!$on('show_status')) {
    } elseif (@$cashbox_d['ubd'] > 0) {
        $status_h = '<div class="pred_order"><div>'.htmlspecialchars(t::wl($rc['item_lang'], 'Receipt CHANGED-REPRINTED', 'ӨЗГЕРТІЛДІ-ҚАЙТА БАСЫЛДЫ')).'</div></div>';
    } elseif ($print > 1) {
        $status_h = '<div class="pred_order"><div>'.htmlspecialchars(t::wl($rc['item_lang'], 'Receipt PRINTED', 'БАСЫЛДЫ')).' · '.$print.'</div></div>';
    }

?>

<link rel="icon" href="/assets/img/logo/favicon-32.png?v=2" />
<link rel="stylesheet" href="/assets/css/print.css?v=<?=@filemtime('../assets/css/print.css')?>" />

<div class="app p<?=$pw?> fs_<?=$rc['font']?> ts_<?=$rc['title_size']?>">
    <div class="head">
        <? if ($on('logo_on') && $rc['logo'] !== ''): ?>
            <div class="rc_logo"><img src="<?=htmlspecialchars($rc['logo'])?>" style="width:<?=(int)$rc['logo_w']?>%"></div>
        <? endif ?>
        <? if ($on('title_on')): ?>
            <div class="branch_name"><?=htmlspecialchars($ptitle)?></div>
        <? endif ?>
        <? if (trim($rc['head_text']) !== ''): ?>
            <div class="rc_htxt"><?=nl2br(htmlspecialchars($rc['head_text']))?></div>
        <? endif ?>
        <?=$status_h?>
    </div>

    
    <? if ($on('show_number') || $on('show_date') || ($on('show_additional') && $cashbox_d['additional'])): ?>
    <div class="head2">
        <? if ($on('show_number')): // big_number: фудкорт — нөмірмен шақыру үшін өте ірі ?>
        <div class="number<?=($on('big_number') ? ' num_big' : '')?>"<?=($on('big_number') ? ' style="font-size:'.($pw == 58 ? 44 : 56).'px;line-height:1.05;font-weight:800;text-align:center;width:100%"' : '')?>><?=($rc_short !== '' ? '№ '.$rc_short : $branch_d['code'].$cashbox_d['number'])?></div>
        <? if ($on('big_number')): // ұзын нөмір қағаз еніне сыйғанша кішірейеді ?><script>(function (n) { var f0 = parseFloat(n.style.fontSize); function fit() { var f = f0; n.style.fontSize = f + 'px'; while (n.scrollWidth > n.clientWidth && f > 14) { f -= 2; n.style.fontSize = f + 'px'; } } fit(); document.addEventListener('DOMContentLoaded', fit); window.addEventListener('load', fit); window.addEventListener('beforeprint', fit); })(document.currentScript.previousElementSibling)</script><? endif ?>
        <? endif ?>
        <? if ($on('show_date')): ?>
        <div class="head_bd">
            <div class=""><b><?=date('d-m-Y, H:i', strtotime($cashbox_d['upd_dt']))?></b></div>
        </div>
        <? endif ?>
        <? if ($on('show_additional') && $cashbox_d['additional']): ?>
            <div class="additional"><?=$cashbox_d['additional']?></div>
        <? endif ?>
    </div>
    <? endif ?>

    <table>
        <tr class="tr_border">
            <td><b><?=$L('l_name')?></b></td>
            <td width="40" align="center"><b><?=$L('l_qty')?></b></td>
            <td width="50" align="right"><b><?=$L('l_sum')?></b></td>
        </tr>

        <? foreach ($items as $sel_d): ?>
            <tr class="tr" valign="top">
                <td align="left"><?=($on('item_num') ? $number.'. ' : '')?><?=$sel_d['pname']?></td>
                <td class="san" align="center"><?=((float)@$sel_d['weight'] > 0 ? fun::kg($sel_d['weight'], @$sel_d['punit'] ?: 'kg') : $sel_d['quantity'])?></td>
                <td align="right"><?=($sel_d['quantity'] * $sel_d['price'])?></td>
            </tr>
            <? $p0 = (int)@$sel_d['price0']; if ($p0 > 0 && $p0 != (int)$sel_d['price'] && (float)@$sel_d['weight'] <= 0): // жол бағасы өзгерген / жеңілдік ?>
            <tr class="tr" valign="top">
                <td align="left" colspan="2"><small>&nbsp;&nbsp;<?=$p0?> → <?=(int)$sel_d['price']?><?=($p0 > (int)$sel_d['price'] ? ' ('.htmlspecialchars(t::wl($rc['item_lang'], 'Receipt line discount', 'жеңілдік')).' '.round(($p0 - (int)$sel_d['price']) * 100 / $p0).'%)' : '')?></small></td>
                <td align="right"><small><?=($p0 > (int)$sel_d['price'] ? '- '.(($p0 - (int)$sel_d['price']) * (int)$sel_d['quantity']) : '')?></small></td>
            </tr>
            <? endif ?>
            <? $number++ ?>
        <? endforeach ?>
        <? $pr_p = $promo_of(@$cashbox_d); if ($pr_p): // Акция жеңілдігі ?>
        <tr class="tr" valign="top">
            <td align="left" colspan="2"><?=(@$cashbox_d['promo_id'] ? htmlspecialchars(t::wl($rc['item_lang'], 'Receipt promotion', 'Акция')).': '.htmlspecialchars($pr_p['label']) : htmlspecialchars(t::wl($rc['item_lang'], 'Receipt Discount', 'Жеңілдік')).((float)$pr_p['pct'] > 0 ? ' −'.$pr_p['pct'].'%' : ''))?></td>
            <td align="right">- <?=$pr_p['sum']?></td>
        </tr>
        <? endif ?>
        <? if ($lc_p && $lc_p['gift'] !== ''): ?>
        <tr class="tr" valign="top">
            <td align="left" colspan="2"><?=htmlspecialchars(t::wl($rc['item_lang'], 'Receipt gift', 'Сыйлық'))?>: <?=htmlspecialchars($lc_p['gift'])?></td>
            <td align="right"><?=($lc_p['disc'] ? '- '.$lc_p['disc'] : '')?></td>
        </tr>
        <? endif ?>
        <? if ($lc_p && $lc_p['paid']): ?>
        <tr class="tr" valign="top">
            <td align="left"><?=htmlspecialchars(t::wl($rc['item_lang'], 'Receipt paid with cashback', 'Кэшбэкпен төленді'))?></td>
            <td align="center"></td>
            <td align="right">- <?=$lc_p['paid']?></td>
        </tr>
        <? endif ?>
        <tr class="tr_sep2"><td colspan="3"></td></tr>
        <tr class="tr_sep1"><td colspan="3"></td></tr>
        <tr class="tr_sep2"><td colspan="3"></td></tr>
        <tr class="tr">
            <td align="left"><b><?=$L('l_total')?></b></td>
            <td></td>
            <td align="right"><b><?=$cashbox_d['total']?></b></td>
        </tr>


        <? // Төлем бөліктері, алынды, сдача (дүкен: предоплата жолы жоқ, ескі тапсырыстарда да)
           $newpay = in_array((string)@$cashbox_d['payment_method'], ['cash', 'qr', 'transfer', 'mixed', 'debt'], true);
           $pparts = []; {
              foreach (['pay_cash' => t::wl($rc['item_lang'], 'Cash', 'Қолма-қол'), 'pay_qr' => 'Kaspi QR', 'pay_transfer' => t::wl($rc['item_lang'], 'Card / transfer', 'Карта / аударым')] as $pk => $pl) if ((int)@$cashbox_d[$pk] > 0) $pparts[] = [$pl, (int)$cashbox_d[$pk]];
              if ((int)@$cashbox_d['pay_received'] > (int)$cashbox_d['pay_cash'] && (int)$cashbox_d['pay_cash'] > 0) { $pparts[] = [t::wl($rc['item_lang'], 'Receipt received', 'Алынды'), (int)$cashbox_d['pay_received']]; $pparts[] = [t::wl($rc['item_lang'], 'Receipt change', 'Қайтарым'), (int)$cashbox_d['pay_change']]; }
           } ?>
        <? if ($pparts): ?><tr class="tr_sep2"><td colspan="3"></td></tr><? endif ?>
        <? foreach ($pparts as $pp): ?>
        <tr class="tr" valign="top">
            <td align="left"><?=htmlspecialchars($pp[0])?></td>
            <td align="center"></td>
            <td align="right"><?=$pp[1]?></td>
        </tr>
        <? endforeach ?>
        <? if ($on('show_topay') && !$newpay): ?>
        <tr class="tr_sep2"><td colspan="3"></td></tr>
        <tr class="tr_sep1"><td colspan="3"></td></tr>
        <tr class="tr_sep2"><td colspan="3"></td></tr>
        <tr class="tr">
            <td align="left"><b><?=$L('l_topay')?></b></td>
            <td></td>
            <td align="right"><b><?=$cashbox_d['pay_cash']?></b></td>
        </tr>
        <? endif ?>
        <? if ((int)@$cashbox_d['debt_sum'] > 0): // қарызға сатылған: қарыз сомасы ?>
        <tr class="tr_sep2"><td colspan="3"></td></tr>
        <tr class="tr">
            <td align="left"><b><?=htmlspecialchars(t::wl($rc['item_lang'], 'Receipt ON CREDIT', 'ҚАРЫЗҒА'))?></b></td>
            <td></td>
            <td align="right"><b><?=(int)$cashbox_d['debt_sum']?></b></td>
        </tr>
        <? endif ?>
    </table>

    <? if ($on('show_client') && (trim((string)$cashbox_d['phone']) !== '' || ($on('show_cashback') && $lc_p && $lc_p['bal'] !== null))): // клиент жоқ болса блок шықпайды ?>
    <div class="clens">
        <div class="clens1"><?=$L('l_client')?></div>
        <div class="clens2">
            <? if ($on('show_phone') && trim((string)$cashbox_d['phone']) !== ''): ?>
            <p><?=$L('l_ph')?>: <b>8<?=$cashbox_d['phone']?></b></p>
            <? endif ?>
            <? if ($on('show_cashback') && $lc_p && $lc_p['bal'] !== null): ?>
            <p><?=htmlspecialchars(t::wl($rc['item_lang'], 'Receipt cashback for order', 'Тапсырыс кэшбэгі'))?>: <b>+<?=$lc_p['earn']?></b></p>
            <p><?=htmlspecialchars(t::wl($rc['item_lang'], 'Receipt cashback balance', 'Кэшбэк балансы'))?>: <b><?=$lc_p['bal']?></b></p>
            <? endif ?>
        </div>
    </div>
    <? endif ?>

    <? if (trim($rc['footer']) !== ''): ?>
        <div class="rc_foot"><?=nl2br(htmlspecialchars($rc['footer']))?></div>
    <? endif ?>

    <? if ($rc_short !== ''): // чек коды: сканерлесе касса осы сатылымды ашады (қайта басу, қайтару) ?>
        <div class="rc_code"><?=bc::svg_any($rc_code, 44, 8)?></div>
    <? endif ?>

</div>


<script type="text/javascript">
    <? if ($pw == 58): ?>document.body.className += ' b58'<? endif ?>

    window.onload = function() {
	    window.print();
    }
</script>
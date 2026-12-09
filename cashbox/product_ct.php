<? include "../config/core.php"; ?>
<? if (!empty($_POST['cashbox_id'])) ppt::use_order((int)$_POST['cashbox_id']); // Оптом / Розница: себеттің точкасының бағасы ?>

<? if (isset($_GET['catalog'])): ?>
    <? 
        $catalog_id = @strip_tags($_POST['catalog_id']); 
        $_SESSION['catalog_id'] = $catalog_id;
    ?>
    <? $cashbox_id = @strip_tags($_POST['cashbox_id']); ?>

    <? $product = db::query("select * from product where catalog_id = '$catalog_id' and arh = 0".bmenu::sql()." order by name_kz asc"); ?>
    <? while ($product_d = mysqli_fetch_assoc($product)): ppt::fix($product_d); ?>
        <? $kgp = un::frac(@$product_d['unit']); $kgu = un::lbl(@$product_d['unit']); ?><div class="hup_rcbi cashbox_add" data-oid="<?=$cashbox_id?>" data-id="<?=$product_d['id']?>"<?=($kgp ? ' data-kg="'.(int)$product_d['price'].'" data-u="'.$kgu.'" data-nm="'.htmlspecialchars(strip_tags((string)$product_d['name_kz'])).'"' : '')?><?=(!empty($product_d['description']) ? ' data-desc="'.htmlspecialchars($product_d['description']).'"' : '')?>>
            <div class=""><?=(!empty($product_d['img']) ? '<img class="kph_img" loading="lazy" alt="" src="'.(preg_match('~^https?://~', $product_d['img']) ? htmlspecialchars($product_d['img']) : $pr_img_url.rawurlencode($product_d['img'])).'" onerror="this.remove()">' : '')?><?=$product_d['name_kz']?></div>
            <div class=""><?=$product_d['price']?> ₸<?=($kgp ? '/'.$kgu : '')?></div>
        </div>
    <? endwhile ?>

    <? exit(); ?>
<? endif ?>


<? // Кассадағы тауар іздеу (атауы бойынша, тек өз компаниясының тауарлары)
if (isset($_GET['search'])):
    if (!$user_id) exit();
    $q = trim(strip_tags(@$_POST['q']));
    $cashbox_id = intval(@$_POST['cashbox_id']);
    if ($q === '') exit();
    $q_sql = mysqli_real_escape_string(db::$connect, addcslashes($q, '%_'));
    $company_sql = mysqli_real_escape_string(db::$connect, $company);
    // Бағасы бойынша іздеу: жазылған мәтіндегі сандар (бос орын, «₸» есепке алынбайды)
    $q_digits = preg_match('/^[\d\s]+(₸|₸)?$/u', $q) ? preg_replace('/\D+/', '', $q) : '';
    $price_sql = $q_digits !== '' ? " or p.price like '%$q_digits%'" : '';
    // Артикул мен штрихкод бойынша да іздейді (004_barcode.sql); дәл штрихкод сәйкес келсе — тізімнің басында
    require_once "../config/barcode.php";
    $bc_order = ''; $bc_cond = '0';
    if (bc::has_article()) $bc_cond .= " or p.article like '%$q_sql%'";
    if (bc::ok()) {
        $bc_cond .= " or p.id in (select product_id from product_barcode where company_id = '$company_sql' and barcode like '%$q_sql%')";
        $bc_order = "(p.id in (select product_id from product_barcode where company_id = '$company_sql' and barcode = '$q_sql')) desc, ";
    }
    $price_sql .= " or ($bc_cond)";

    $product = db::query("select p.*, ($bc_cond) as bc_hit from product p
        inner join product_catalog c on c.id = p.catalog_id
        where c.company_id = '$company_sql' and c.arh is null and p.arh = 0".bmenu::sql('p.')."
        and (p.name_kz like '%$q_sql%' or p.name_ru like '%$q_sql%'$price_sql)
        order by {$bc_order}p.name_kz asc limit 300");

    // Атауда HTML (мысалы <b class="cl_red">КОЛА</b>) болуы мүмкін: тегтерді алып тастап, мәтін бойынша сүзгілейміз
    $found = [];
    while ($product && ($row = mysqli_fetch_assoc($product))) {
        $plain = strip_tags($row['name_kz']).' '.strip_tags($row['name_ru']);
        $hit = function_exists('mb_stripos') ? mb_stripos($plain, $q, 0, 'UTF-8') : stripos($plain, $q);
        if ($hit === false && $q_digits !== '' && strpos((string)$row['price'], $q_digits) !== false) $hit = 0;
        if ($hit === false && !empty($row['bc_hit'])) $hit = 0; // артикул / штрихкод сәйкес келді
        if ($hit !== false) $found[] = $row;
        if (count($found) >= 40) break;
    }
?>
    <? if (count($found)): ?>
        <? foreach ($found as $product_d): ppt::fix($product_d); ?>
            <? $kgp = un::frac(@$product_d['unit']); $kgu = un::lbl(@$product_d['unit']); ?><div class="hup_rcbi cashbox_add" data-oid="<?=$cashbox_id?>" data-id="<?=$product_d['id']?>"<?=($kgp ? ' data-kg="'.(int)$product_d['price'].'" data-u="'.$kgu.'" data-nm="'.htmlspecialchars(strip_tags((string)$product_d['name_kz'])).'"' : '')?><?=(!empty($product_d['description']) ? ' data-desc="'.htmlspecialchars($product_d['description']).'"' : '')?>>
                <div class=""><?=(!empty($product_d['img']) ? '<img class="kph_img" loading="lazy" alt="" src="'.(preg_match('~^https?://~', $product_d['img']) ? htmlspecialchars($product_d['img']) : $pr_img_url.rawurlencode($product_d['img'])).'" onerror="this.remove()">' : '')?><?=$product_d['name_kz']?></div>
                <div class=""><?=$product_d['price']?> ₸<?=($kgp ? '/'.$kgu : '')?></div>
            </div>
        <? endforeach ?>
    <? else: ?>
        <div class="hup_search_empty"><?=sprintf(t::w('Nothing found', '«%s» бойынша тауар табылмады'), htmlspecialchars($q))?></div>
    <? endif ?>
    <? exit(); ?>
<? endif ?>

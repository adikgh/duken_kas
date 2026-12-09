<?

   date_default_timezone_set('Asia/Aqtau'); // var.php-дағы $datetime (ins_dt) сменамен бір уақытта болуы үшін — бәрінен бұрын
   require 'db.php';
   require 'fun.php';
   require 'product.php';
   require 't.php';
   // require 'smsc_api.php';
   require 'var.php';
   require_once __DIR__.'/sys_set.php'; // жүйе кілттері базада (sys_setting)

   class core {
      public static $user_id = false;
      public static $user_r = false;
      public static $user_data = array();

      public function __construct() {
         new db; new t; new fun; new product;
         $time = 3600 * 24 * 365;
         // ini_set('session.gc_maxlifetime', $time);
         // ini_set('session.cookie_lifetime', $time);
         session_set_cookie_params($time);
         session_start();
         date_default_timezone_set('Asia/Aqtau');
         $this->authorize();
      }

      private function authorize() {
         $user_id = false;
         $user_pc = false;

         if (isset($_COOKIE['upi']) && isset($_COOKIE['upc'])) {
            $user_id = (int)$_COOKIE['upi'];
            $user_pc = preg_replace('/\D/', '', (string)$_COOKIE['upc']);
         }
         if ($user_id && $user_pc) {
            // POS коды company_staff кестесінде. Кассаға рұқсаты жоқ лауазым (Маркетолог, config/roles.php) кірмейді
            require_once __DIR__.'/roles.php';
            $nk = implode(',', array_map('intval', roles::no_kassa()));
            $user = db::query("SELECT u.* FROM user u JOIN company_staff s ON s.user_id = u.id WHERE u.id = '$user_id' and s.code = '$user_pc' and (s.positions_id is null or s.positions_id not in ($nk)) limit 1");
            if (mysqli_num_rows($user)) {
               $user_data = mysqli_fetch_assoc($user);
               if ($user_data['right']) {
                  self::$user_id = $user_id;
                  self::$user_data = $user_data;
               } else $this->user_unset();
            } else $this->user_unset();
         }
      }
   
      public function user_unset() {
         self::$user_id = false;
         self::$user_data = array();
         setcookie('upi', '', time(), '/');
         setcookie('upc', '', time(), '/');
      }

   }


   // data
   $core = new core;
   $token = sys_set('tg_token'); // Telegram бот (dev ▸ Telegram бот)
   $user = core::$user_data;
   $user_id = @$user['id'];
   $user_right = fun::user_staffw($user_id);



   // 
   $site = mysqli_fetch_array(db::query("select * from `site` where name = 'kassa'"));
   
   // company
   $company = 1; 
   if (@$user_right['company_id']) $company = $user_right['company_id'];
   else {
      // компания id емес, code арқылы: ?company=n990 (базада #n990)
      if (isset($_GET['company'])) {
         $gc = '#'.preg_replace('/[^a-z0-9]/', '', strtolower((string)$_GET['company']));
         $gr = mysqli_fetch_assoc(db::query("select * from company where lower(code) = '$gc' limit 1"));
         if ($gr) $_SESSION['company'] = (int)@$gr['merged_into'] ?: (int)$gr['id']; // біріктірілген → негізгі компания
      }
      if (isset($_SESSION['company'])) $company = $_SESSION['company'];
   }

   // тариф: модульдер, лимиттер, жазылым мерзімі (config/plan.php). Жолақ, ал жабу қосулы болса — жабу.
   require_once __DIR__.'/plan.php';
   plan::load($company);
   if (!empty($user_id) && $company) plan::gate(); // төлемесе / модуль жоқ болса жабылады (dev ▸ Тарифтер ▸ «Төлемесе жабу» қосулы болса ғана)

   // точка баптаулары (bt::ot, bt::bs_save) мен bt сөздері (config/biz_types.php)
   require_once __DIR__.'/biz_types.php';

   // 2026-12-08 (Duken): склад (config/stock.php). Тапсырыс өзгеретін get.php сұранысынан кейін тауар қалдығы түзеледі
   require_once __DIR__.'/stock.php';
   require_once __DIR__.'/unit.php';
   require_once __DIR__.'/paytypes.php'; // төлем түрлері + «Қарызға сату» қосқышы (036)
   stk::hook($_GET, $_POST);



   // branch
   $branch = 1; 
   if (@$user_right['branch_id']) $branch = $user_right['branch_id'];
   else {
      if (isset($_GET['branch'])) if ($_GET['branch'] == 1 || $_GET['branch'] == 2) $_SESSION['branch'] = $_GET['branch'];
      if (isset($_SESSION['branch'])) $branch = $_SESSION['branch'];
   }
   // точка бойынша бөлек мәзір (config/bmenu.php): қосулы болса точка — оператордікі не кассада таңдалғаны
   require_once __DIR__.'/bmenu.php';
   bmenu::load($company, $user_right, $user_id);
   if (bmenu::$on) $branch = bmenu::$br;
   // Оптом / Розница точкалары (config/ppoint.php, 035): кассир өз точкасында, баға сол точканың түрімен. 2+ точкасы бар кассир
   // PIN-нен кейін /point/ бетінде таңдайды. Бөлек мәзір (bmenu) қосулы компанияда іске қосылмайды.
   require_once __DIR__.'/ppoint.php';
   if (!bmenu::$on && $user_id) {
      ppt::load($company, $user_right);
      if (ppt::$br) $branch = ppt::$br;
      elseif (ppt::need_pick() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && basename((string)@$_SERVER['SCRIPT_NAME']) === 'index.php'
         && !preg_match('~^/(point/)?index\.php$~', (string)@$_SERVER['SCRIPT_NAME'])) { // тек беттер (index.php), AJAX емес
         header('location: /point/'); exit;
      }
   }

<?php
declare(strict_types=1);
date_default_timezone_set('Africa/Kigali');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
const WA = '250789024222';
const DELIVERY_FEE = 1000;
$databasePath = getenv('SQLITE_PATH');
if ($databasePath === false || trim($databasePath) === '') $databasePath = __DIR__.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'tsaper-shop.sqlite';
elseif (!preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)~', $databasePath)) $databasePath = __DIR__.DIRECTORY_SEPARATOR.$databasePath;
$databaseDirectory = dirname($databasePath);
if (!is_dir($databaseDirectory) && !mkdir($databaseDirectory, 0775, true) && !is_dir($databaseDirectory)) {
    throw new RuntimeException('Unable to create the SQLite database directory: '.$databaseDirectory);
}
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    throw new RuntimeException('The PDO SQLite driver is required. Enable pdo_sqlite in php.ini and restart Apache.');
}
$pdo = new PDO('sqlite:'.$databasePath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('PRAGMA busy_timeout = 5000');
$pdo->exec("CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name_en TEXT NOT NULL,
    name_rw TEXT,
    slug TEXT NOT NULL UNIQUE,
    department TEXT NOT NULL DEFAULT 'clothes_shoes',
    active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name_en TEXT NOT NULL,
    name_rw TEXT,
    description TEXT,
    description_rw TEXT,
    category_id INTEGER NOT NULL,
    price INTEGER NOT NULL,
    stock INTEGER NOT NULL DEFAULT 0,
    image TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(category_id) REFERENCES categories(id) ON UPDATE CASCADE
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer TEXT NOT NULL,
    phone TEXT NOT NULL,
    address TEXT NOT NULL,
    total INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    created_by INTEGER,
    processed_by INTEGER,
    buyer_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(buyer_id) REFERENCES buyer_accounts(id) ON DELETE SET NULL
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER,
    category_id INTEGER,
    name TEXT NOT NULL,
    price INTEGER NOT NULL,
    qty INTEGER NOT NULL,
    FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE SET NULL,
    FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS product_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    image TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    UNIQUE (product_id,image),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS buyer_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    phone TEXT,
    password TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS admins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    email TEXT UNIQUE,
    role TEXT NOT NULL DEFAULT 'admin',
    is_active INTEGER NOT NULL DEFAULT 1
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_permissions (
    admin_id INTEGER NOT NULL,
    permission TEXT NOT NULL,
    PRIMARY KEY (admin_id,permission),
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
)");
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_products_category ON products(category_id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_order_items_category ON order_items(category_id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_created ON orders(created_at)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_created_by ON orders(created_by)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_processed_by ON orders(processed_by)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_buyer_id ON orders(buyer_id)');
$pdo->exec("CREATE TABLE IF NOT EXISTS app_metadata (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
)");
$pdo->exec("INSERT OR IGNORE INTO categories(name_en,name_rw,slug,department,sort_order) VALUES
    ('Clothes','Imyenda','clothes','clothes_shoes',1),
    ('Cosmetics','Ibikoresho by’ubwiza','cosmetics','cosmetics',2)");
$sampleStatus = $pdo->prepare("SELECT value FROM app_metadata WHERE key='sample_data'");
$sampleStatus->execute();
if ($sampleStatus->fetchColumn() === false) {
    $hasExistingShopData = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() > 0
        || (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() > 0
        || (int)$pdo->query('SELECT COUNT(*) FROM buyer_accounts')->fetchColumn() > 0;
    $pdo->beginTransaction();
    try {
        if (!$hasExistingShopData) {
            $sampleData = file_get_contents(__DIR__.DIRECTORY_SEPARATOR.'sample-data.sql');
            if ($sampleData === false) throw new RuntimeException('Unable to read the SQLite sample data file.');
            $pdo->exec($sampleData);
            $sampleValue = 'imported';
        } else {
            $sampleValue = 'skipped-existing-data';
        }
        $pdo->prepare("INSERT INTO app_metadata(key,value) VALUES('sample_data',?)")->execute([$sampleValue]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
$pdo->exec("UPDATE categories SET department='cosmetics' WHERE LOWER(slug) LIKE '%cosmetic%' OR LOWER(name_en) LIKE '%cosmetic%'");
$pdo->exec("UPDATE order_items SET category_id=(SELECT category_id FROM products WHERE products.id=order_items.product_id)
    WHERE category_id IS NULL AND product_id IS NOT NULL");
$pdo->exec("INSERT OR IGNORE INTO product_images(product_id,image,sort_order)
    SELECT id,image,0 FROM products WHERE image IS NOT NULL AND image<>''");
foreach ([['admin','admin123','admin'],['manager','manager123','manager']] as $seed) {
    [$username, $plain, $role] = $seed;
    $exists = $pdo->prepare('SELECT id FROM admins WHERE username = ? LIMIT 1');
    $exists->execute([$username]);
    if (!$exists->fetch()) {
        $pdo->prepare('INSERT INTO admins(username,password,role) VALUES(?,?,?)')->execute([$username, password_hash($plain, PASSWORD_DEFAULT), $role]);
    }
}
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'rw'], true)) $_SESSION['lang'] = $_GET['lang'];
$L = $_SESSION['lang'] ?? 'en';
$APP_BASE = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')),'/');
$T = [
 'en'=>['shop'=>'Shop','all'=>'All','clothes'=>'Clothes','cosmetics'=>'Cosmetics','search'=>'Search products','add'=>'Add to cart','soldout'=>'Sold out','left'=>'left','cart'=>'Cart','empty'=>'Your cart is empty. Find something you love.','remove'=>'Remove','total'=>'Total','subtotal'=>'Subtotal','delivery'=>'Transport fee','pay'=>'Total to pay','complete'=>'Complete order','choose'=>'Choose an area','location'=>'Delivery area','Nyagatare'=>'Nyagatare','outside'=>'Outside Nyagatare','items'=>'items','name'=>'Full name','phone'=>'Phone number','address'=>'Delivery address','send'=>'Send order on WhatsApp','qty'=>'Qty','none'=>'No products found. Try another search.','stockerr'=>'Not enough stock for: ','hello'=>'Hello, I would like to order:','cust'=>'Customer','tel'=>'Phone','addr'=>'Address','hero'=>'Style that feels like you.','sub'=>'Fresh fashion and beauty finds, delivered across Rwanda.','update'=>'Update','popular'=>'Popular right now','discover'=>'Discover our most loved finds','browse'=>'Browse the collection','categories'=>'Shop by category','featured'=>'Find your next favorite','shopByCategory'=>'Find your style','viewAllProducts'=>'View all products','allProducts'=>'All products','exploreCategory'=>'Explore category','admin'=>'Admin','view'=>'View cart','added'=>'Added to your cart'],
 'rw'=>['shop'=>'Iduka','all'=>'Byose','clothes'=>'Imyenda','cosmetics'=>'Ibikoresho by’ubwiza','search'=>'Shakisha ibicuruzwa','add'=>'Shyira mu igare','soldout'=>'Byashize','left'=>'bisigaye','cart'=>'Igare','empty'=>'Igare ryawe ririmo ubusa. Hitamo ibyo ukunda.','remove'=>'Kuramo','total'=>'Igiteranyo','subtotal'=>'Igiteranyo cy’ibicuruzwa','delivery'=>'Amafaranga yo kugeza','pay'=>'Igiteranyo cyo kwishyura','complete'=>'Rangiza gutumiza','choose'=>'Hitamo aho uri','location'=>'Aho kugeza ibicuruzwa','Nyagatare'=>'Nyagatare','outside'=>'Hanze ya Nyagatare','items'=>'ibicuruzwa','name'=>'Amazina yose','phone'=>'Nimero ya telefoni','address'=>'Aho tuzakugezaho','send'=>'Ohereza kuri WhatsApp','qty'=>'Umubare','none'=>'Nta bicuruzwa byabonetse. Gerageza gushakisha ukundi.','stockerr'=>'Nta bihagije bisigaye kuri: ','hello'=>'Muraho, ndashaka gutumiza:','cust'=>'Umukiriya','tel'=>'Telefoni','addr'=>'Aderesi','hero'=>'Imideri ijyanye nawe.','sub'=>'Imyambaro n’ibikoresho by’ubwiza, tubikugezaho mu Rwanda.','update'=>'Hindura','popular'=>'Ibikunzwe ubu','discover'=>'Ibicuruzwa bikunzwe cyane','browse'=>'Reba ibicuruzwa','categories'=>'Gura ukurikije icyiciro','featured'=>'Hitamo icyo ukunda','shopByCategory'=>'Hitamo imideri yawe','viewAllProducts'=>'Reba ibicuruzwa byose','allProducts'=>'Ibicuruzwa byose','exploreCategory'=>'Reba icyiciro','admin'=>'Ubuyobozi','view'=>'Reba mu igare','added'=>'Byashyizwe mu igare'],
];
$T['en'] += [
 'contact'=>'Contact','categoryNav'=>'Browse categories','contactEyebrow'=>'WE ARE HERE TO HELP','contactTitle'=>'Let’s talk.','contactIntro'=>'Questions about an item, an order or delivery? Choose WhatsApp for a quick conversation, or send us a message by email.','contactWhatsapp'=>'Chat on WhatsApp','contactWhatsappHint'=>'Usually the quickest way to reach us.','contactWhatsappMessage'=>'Hello, I have a question for TSAPER SHOP.','contactEmailTitle'=>'Send us an email','contactEmailHint'=>'Fill out the form and we’ll get back to you.','contactName'=>'Your name','contactEmail'=>'Your email address','contactSubject'=>'Subject','contactMessage'=>'How can we help?','contactSend'=>'Send message','contactSendingUnavailable'=>'Email messaging is not configured yet. Please contact us on WhatsApp.','contactSent'=>'Thanks for reaching out. Your message has been sent.','contactSendError'=>'We could not send your message right now. Please try WhatsApp or try again later.','contactValidation'=>'Please check your name, email, subject and message, then try again.','contactWait'=>'Please wait a little before sending another message.','contactSetupNote'=>'Email replies will be sent to the address you provide.','contactNamePlaceholder'=>'e.g. Aline Uwimana','contactSubjectPlaceholder'=>'How can we help?','contactMessagePlaceholder'=>'Tell us a little about your question or order.','contactBack'=>'Back to the shop','shopLocationTitle'=>'Visit our shop','shopLocation'=>'NYAGATARE Near Bus Park',
];
$T['rw'] += [
 'contact'=>'Twandikire','categoryNav'=>'Hitamo ibyiciro','contactEyebrow'=>'TWITEGUYE KUGUFASHA','contactTitle'=>'Tuganire.','contactIntro'=>'Ufite ikibazo ku gicuruzwa, ku byo watumije cyangwa ku kugeza ibicuruzwa? Twandikire kuri WhatsApp cyangwa utwoherereze ubutumwa kuri imeri.','contactWhatsapp'=>'Twandikire kuri WhatsApp','contactWhatsappHint'=>'Uburyo bwihuse bwo kutugeraho.','contactWhatsappMessage'=>'Muraho, mfite ikibazo nshaka kubaza TSAPER SHOP.','contactEmailTitle'=>'Twoherereze imeri','contactEmailHint'=>'Uzuza iyi fomu tuzasubiza ubutumwa bwawe.','contactName'=>'Amazina yawe','contactEmail'=>'Aderesi ya imeri yawe','contactSubject'=>'Umutwe w’ubutumwa','contactMessage'=>'Twagufasha dute?','contactSend'=>'Ohereza ubutumwa','contactSendingUnavailable'=>'Kohereza imeri ntibirashyirwaho. Twandikire kuri WhatsApp.','contactSent'=>'Urakoze kutwandikira. Ubutumwa bwawe bwoherejwe.','contactSendError'=>'Ubutumwa ntibwashoboye koherezwa ubu. Gerageza WhatsApp cyangwa wongere nyuma.','contactValidation'=>'Reba amazina, imeri, umutwe n’ubutumwa wongere ugerageze.','contactWait'=>'Tegereza gato mbere yo kohereza ubundi butumwa.','contactSetupNote'=>'Imeri yawe ni yo izakoreshwa mu kugusubiza.','contactNamePlaceholder'=>'Urugero: Aline Uwimana','contactSubjectPlaceholder'=>'Twagufasha dute?','contactMessagePlaceholder'=>'Twandikire utubwire ikibazo cyangwa ibijyanye n’ibyo watumije.','contactBack'=>'Subira mu iduka','shopLocationTitle'=>'Dusure mu iduka','shopLocation'=>'NYAGATARE hafi ya Sitasiyo ya Bus',
];
 $T['en'] += ['contactAutoReplySubject'=>'We received your message | TSAPER SHOP','contactAutoReplyHeading'=>'We received your message','contactAutoReplyGreeting'=>'Hello','contactAutoReplyReceived'=>'Thank you for contacting TSAPER SHOP. Your message has been received by our team, and we will review it as soon as possible.','contactAutoReplyNoReply'=>'Please do not reply to this email. This inbox is not monitored.','contactAutoReplyFollowUp'=>'If you need more help, please send a new message using the contact form on our website.','contactAutoReplySignoff'=>'Thank you for choosing TSAPER SHOP.','contactAutoReplyError'=>'Your message reached our team, but we could not send the automatic confirmation email.'];
 $T['rw'] += ['contactAutoReplySubject'=>'Twakiriye ubutumwa bwawe | TSAPER SHOP','contactAutoReplyHeading'=>'Twakiriye ubutumwa bwawe','contactAutoReplyGreeting'=>'Muraho','contactAutoReplyReceived'=>'Murakoze kutwandikira TSAPER SHOPGGROUP. Itsinda ryacu ryakiriye ubutumwa kandi rigiye kubusuzuma vuba bishoboka.','contactAutoReplyNoReply'=>'Ntugasubize iyi imeri. Iyi aderesi ntigenzurwa.','contactAutoReplyFollowUp'=>'Niba ukeneye ubundi bufasha, ongera utwoherereze ubutumwa ukoresheje ifishi yo kutwandikira iri ku rubuga rwacu.','contactAutoReplySignoff'=>'Murakoze guhitamo TSAPER SHOP.','contactAutoReplyError'=>'Ubutumwa bwawe bwageze ku itsinda ryacu, ariko ntitwashoboye kohereza imeri yemeza ko bwakiriwe.'];
  $T['en'] += [
   'buyerAccount'=>'My account','buyerSignIn'=>'Sign in','buyerSignUp'=>'Create account','buyerSignOut'=>'Sign out','buyerDashboard'=>'Your account','buyerWelcome'=>'Welcome back','buyerDescription'=>'Sign in or create an account to keep your orders together. Guest checkout is always available.','buyerName'=>'Full name','buyerEmail'=>'Email address','buyerPassword'=>'Password','buyerConfirmPassword'=>'Confirm password','buyerPhone'=>'Phone number','buyerSignInButton'=>'Sign in','buyerCreateButton'=>'Create account','buyerOrders'=>'Your orders','buyerNoOrders'=>'No orders are linked to your account yet. Place an order while signed in and it will appear here.','buyerGuestTitle'=>'Track a guest order','buyerGuestIntro'=>'No account needed. Enter the order number and phone number used at checkout.','buyerOrderNumber'=>'Order number','buyerTrackButton'=>'Find order','buyerTrackError'=>'We could not find an order matching that number and phone. Check the details and try again.','buyerAccountError'=>'The email or password is incorrect.','buyerEmailUsed'=>'An account already uses this email address. Sign in instead.','buyerPasswordShort'=>'Use a password with at least 10 characters.','buyerPasswordMismatch'=>'The passwords do not match.','buyerInvalidDetails'=>'Enter a valid name and email address.','buyerStatus'=>'Order status','buyerPlaced'=>'Placed','buyerItems'=>'Items','buyerTotal'=>'Order total','buyerAddress'=>'Delivery address','buyerTrackLink'=>'Track an order','buyerExistingAccount'=>'Already have an account?','buyerNoAccount'=>'New to TSAPER SHOP?','buyerOptionalCheckout'=>'You can check out as a guest. Sign in to save this order to your account.','buyerAccountLinked'=>'This order will be saved to your account.','buyerCancelled'=>'This order was cancelled.','buyerCompleted'=>'Order complete','buyerProgress'=>'Order progress',
  ];
  $T['rw'] += [
   'buyerAccount'=>'Konti yanjye','buyerSignIn'=>'Injira','buyerSignUp'=>'Fungura konti','buyerSignOut'=>'Sohoka','buyerDashboard'=>'Konti yawe','buyerWelcome'=>'Murakaza neza','buyerDescription'=>'Injira cyangwa ufungure konti kugira ngo ubone ibyo watumije. Ushobora no gutumiza udafite konti.','buyerName'=>'Amazina yose','buyerEmail'=>'Imeyili','buyerPassword'=>'Ijambo ry’ibanga','buyerConfirmPassword'=>'Emeza ijambo ry’ibanga','buyerPhone'=>'Nimero ya telefoni','buyerSignInButton'=>'Injira','buyerCreateButton'=>'Fungura konti','buyerOrders'=>'Ibyo watumije','buyerNoOrders'=>'Nta byo watumije bihujwe na konti yawe. Ibyo utumije winjiye bizagaragara hano.','buyerGuestTitle'=>'Kurikirana ibyo watumije udafite konti','buyerGuestIntro'=>'Konti si ngombwa. Andika nimero y’icyo watumije na telefoni wakoresheje wishyura.','buyerOrderNumber'=>'Nimero y’icyo watumije','buyerTrackButton'=>'Shaka ibyo watumije','buyerTrackError'=>'Nta byo watumije bihuye na nimero na telefoni watanze. Ongera urebe neza.','buyerAccountError'=>'Imeyili cyangwa ijambo ry’ibanga si byo.','buyerEmailUsed'=>'Iyi meyili isanzwe ifite konti. Injira aho gufungura indi.','buyerPasswordShort'=>'Ijambo ry’ibanga rigomba kugira inyuguti nibura 10.','buyerPasswordMismatch'=>'Amagambo y’ibanga ntiyahuye.','buyerInvalidDetails'=>'Andika amazina n’imeyili byemewe.','buyerStatus'=>'Imiterere y’icyo watumije','buyerPlaced'=>'Byatumijwe','buyerItems'=>'Ibicuruzwa','buyerTotal'=>'Igiteranyo','buyerAddress'=>'Aho bizagezwa','buyerTrackLink'=>'Kurikirana ibyo watumije','buyerExistingAccount'=>'Usanzwe ufite konti?','buyerNoAccount'=>'Ni ubwa mbere kuri TSAPER SHOP?','buyerOptionalCheckout'=>'Ushobora gutumiza udafite konti. Injira kugira ngo ibyo utumije bibikwe kuri konti yawe.','buyerAccountLinked'=>'Ibyo utumije bizabikwa kuri konti yawe.','buyerCancelled'=>'Ibyo watumije byahagaritswe.','buyerCompleted'=>'Byarangiye','buyerProgress'=>'Intambwe z’itumiza',
  ];
  $T['en'] += ['guide'=>'Buying guide','social'=>'Social media','footerTagline'=>'Style and beauty, delivered with care across Rwanda.','connect'=>'Connect with us','guideTitle'=>'A simple guide to ordering','guideIntro'=>'Find what you love, review your cart, and send your order through WhatsApp.','guideStep1Title'=>'Browse the collection','guideStep1'=>'Explore products by category or use search to find a specific item. Product cards show the price and availability.','guideStep2Title'=>'Add items to your cart','guideStep2'=>'Choose a quantity and select Add to cart. The cart sidebar opens automatically so you can review the item you selected.','guideStep3Title'=>'Review and manage your cart','guideStep3'=>'In the sidebar, adjust quantities, remove items, and check the subtotal, 1,000 RWF transport fee, and total before continuing.','guideStep4Title'=>'Complete your order','guideStep4'=>'Select Complete order, enter your name, phone number, delivery area, and address, then send the prepared order details on WhatsApp.','guideFee'=>'A flat 1,000 RWF transport fee is added to every order.','guideCta'=>'Start shopping','guideBack'=>'Back to the shop','each'=>'per item','close'=>'Close','continue'=>'Continue shopping','yourItems'=>'Your items','transportNote'=>'A flat 1,000 RWF transport fee is added to every order.','orderSummary'=>'Order summary','deliveryStep'=>'Step 2 · Delivery','deliveryPrompt'=>'Tell us where to deliver your order.','detailsError'=>'Please complete all required delivery details.','addressHint'=>'District, sector, street or nearby landmark','orderNow'=>'Order now','details'=>'View details','gallery'=>'Product photos','photoCount'=>'Upload at least 3 photos for a new product (up to 8 total).','photos'=>'Photos','stock'=>'In stock','outOfStock'=>'Out of stock','back'=>'Back to shop','photoRequired'=>'Upload at least 3 product photos.','photoLimit'=>'A product can have up to 8 photos.','photoError'=>'One or more photos are invalid or could not be uploaded.'];
 $T['rw'] += ['guide'=>'Uko wagura','social'=>'Imbuga nkoranyambaga','footerTagline'=>'Imideri n’ubwiza, tubikugezaho mu Rwanda tubyitayeho.','connect'=>'Dukurikire','guideTitle'=>'Uko watumiza mu buryo bworoshye','guideIntro'=>'Hitamo ibyo ukunda, urebe ibiri mu igare, hanyuma utwoherereze ubutumwa kuri WhatsApp.','guideStep1Title'=>'Reba ibicuruzwa','guideStep1'=>'Reba ibicuruzwa ukurikije ibyiciro cyangwa ukoreshe aho gushakisha. Buri gicuruzwa kigaragaza igiciro n’uko gihari.','guideStep2Title'=>'Shyira ibicuruzwa mu igare','guideStep2'=>'Hitamo umubare ushaka, ukande Shyira mu igare. Agasanduku k’igare karafunguka kugira ngo urebe igicuruzwa wahisemo.','guideStep3Title'=>'Reba kandi uhindure ibiri mu igare','guideStep3'=>'Mu ruhande rw’igare, hindura umubare cyangwa ukuremo igicuruzwa. Reba igiteranyo cy’ibicuruzwa, amafaranga 1.000 yo kugeza, n’amafaranga yose mbere yo gukomeza.','guideStep4Title'=>'Rangiza gutumiza','guideStep4'=>'Kanda Rangiza gutumiza, wandike amazina, nimero ya telefoni, aho uherereye n’aderesi, hanyuma wohereze ibisobanuro byateguwe kuri WhatsApp.','guideFee'=>'Buri gutumiza kongerwaho amafaranga 1.000 yo kugeza.','guideCta'=>'Tangira guhaha','guideBack'=>'Subira mu iduka','each'=>'kuri kimwe','close'=>'Funga','continue'=>'Komeza guhaha','yourItems'=>'Ibicuruzwa byawe','transportNote'=>'Buri gutumiza kongerwaho amafaranga 1.000 yo kugeza.','orderSummary'=>'Incamake y’ibyo watumije','deliveryStep'=>'Intambwe ya 2 · Aho kugeza','deliveryPrompt'=>'Tanga amakuru y’aho twageza ibyo watumije.','detailsError'=>'Uzuza amakuru yose asabwa yo kugeza ibicuruzwa.','addressHint'=>'Akarere, umurenge, umuhanda cyangwa ahantu hazwi hafi aho','orderNow'=>'Tumiza nonaha','details'=>'Reba ibisobanuro','gallery'=>'Amafoto y’igicuruzwa','photoCount'=>'Ku gicuruzwa gishya shyiraho nibura amafoto 3 (ntarenze 8 yose hamwe).','photos'=>'Amafoto','stock'=>'Birahari','outOfStock'=>'Ntibihari','back'=>'Subira mu iduka','photoRequired'=>'Shyiraho nibura amafoto 3 y’igicuruzwa.','photoLimit'=>'Igicuruzwa gishobora kugira amafoto 8 ntarengwa.','photoError'=>'Ifoto imwe cyangwa nyinshi ntizemewe cyangwa ntizashoboye koherezwa.'];
 $T['en'] += ['continue'=>'Continue shopping','yourItems'=>'Your items','transportNote'=>'A flat 1,000 RWF transport fee is added to every order.','orderSummary'=>'Order summary','deliveryStep'=>'Step 2 · Delivery','deliveryPrompt'=>'Tell us where to deliver your order.','detailsError'=>'Please complete all required delivery details.','addressHint'=>'District, sector, street or nearby landmark','orderNow'=>'Order now','details'=>'View details','gallery'=>'Product photos','photoCount'=>'Upload at least 3 photos for a new product (up to 8 total).','photos'=>'Photos','stock'=>'In stock','outOfStock'=>'Out of stock','back'=>'Back to shop','photoRequired'=>'Upload at least 3 product photos.','photoLimit'=>'A product can have up to 8 photos.','photoError'=>'One or more photos are invalid or could not be uploaded.'];
 $T['rw'] += ['continue'=>'Komeza guhaha','yourItems'=>'Ibicuruzwa byawe','transportNote'=>'Buri gutumiza kongerwaho amafaranga 1.000 yo kugeza.','orderSummary'=>'Incamake y’ibyo watumije','deliveryStep'=>'Intambwe ya 2 · Aho kugeza','deliveryPrompt'=>'Tanga amakuru y’aho twageza ibyo watumije.','detailsError'=>'Uzuza amakuru yose asabwa yo kugeza ibicuruzwa.','addressHint'=>'Akarere, umurenge, umuhanda cyangwa ahantu hazwi hafi aho','orderNow'=>'Tumiza nonaha','details'=>'Reba ibisobanuro','gallery'=>'Amafoto y’igicuruzwa','photoCount'=>'Ku gicuruzwa gishya shyiraho nibura amafoto 3 (ntarenze 8 yose hamwe).','photos'=>'Amafoto','stock'=>'Birahari','outOfStock'=>'Ntibihari','back'=>'Subira mu iduka','photoRequired'=>'Shyiraho nibura amafoto 3 y’igicuruzwa.','photoLimit'=>'Igicuruzwa gishobora kugira amafoto 8 ntarengwa.','photoError'=>'Ifoto imwe cyangwa nyinshi ntizemewe cyangwa ntizashoboye koherezwa.'];
 $T['en']['photoCount'] = 'For a new product, upload at least 2 additional photos (3 total with the cover; up to 8 total).';
 $T['en']['photoRequired'] = 'Choose a cover and upload at least 2 additional product photos.';
 $T['rw']['photoCount'] = 'Ku gicuruzwa gishya, shyiraho andi mafoto nibura 2 (yose hamwe 3 uhereye ku gifoto cy’igifuniko; ntarenze 8).';
 $T['rw']['photoRequired'] = 'Hitamo ifoto y’igifuniko ushyireho n’andi mafoto nibura 2.';
 $T['en'] += ['paymentMethod'=>'Payment method','paymentInstructions'=>'Pay the total using your selected method. Confirm the recipient name before sending.','paymentError'=>'Please choose a valid payment method.'];
 $T['rw'] += ['paymentMethod'=>'Uburyo bwo kwishyura','paymentInstructions'=>'Ishyura amafaranga yose ukoresheje uburyo wahisemo. Banza urebe neza amazina y’uwo wohereza.','paymentError'=>'Hitamo uburyo bwo kwishyura bwemewe.'];
function t(string $k): string { global $T,$L; return $T[$L][$k] ?? $k; }
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function money($n): string { return number_format((int)$n).' RWF'; }
function currentBuyer(): ?array {
    if (empty($_SESSION['buyer_id'])) return null;
    $statement = $GLOBALS['pdo']->prepare('SELECT id,full_name,email,phone FROM buyer_accounts WHERE id=?');
    $statement->execute([(int)$_SESSION['buyer_id']]);
    $buyer = $statement->fetch();
    if (!$buyer) unset($_SESSION['buyer_id']);
    return $buyer ?: null;
}
function buyerCsrfToken(): string {
    if (empty($_SESSION['buyer_csrf'])) $_SESSION['buyer_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['buyer_csrf'];
}
function pname(array $r): string { global $L; return $L==='rw' && !empty($r['name_rw']) ? $r['name_rw'] : ($r['name_en'] ?? ''); }
function productUrl(array $product): string {
 global $APP_BASE;
 $name = (string)($product['name_en'] ?? '');
 $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
 $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $transliterated === false ? $name : $transliterated), '-'));
 return $APP_BASE.'/product/'.(int)$product['id'].'/'.($slug !== '' ? $slug : 'item');
}
function siteBaseUrl(): string {
 global $APP_BASE;
 $configured = getenv('SITE_URL');
 if ($configured !== false && trim($configured) !== '') {
  $parts = parse_url(trim($configured));
  if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
   throw new RuntimeException('SITE_URL must be an absolute HTTP or HTTPS application URL without credentials, query, or fragment.');
  }
  if (!preg_match('/\A(?:localhost|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*|\[[0-9a-f:]+\])\z/i', $parts['host'])) {
   throw new RuntimeException('SITE_URL contains an invalid host.');
  }
  $base = strtolower($parts['scheme']).'://'.$parts['host'];
  if (isset($parts['port'])) {
   if ($parts['port'] < 1 || $parts['port'] > 65535) throw new RuntimeException('SITE_URL contains an invalid port.');
   $base .= ':'.$parts['port'];
  }
  return $base.rtrim($parts['path'] ?? '', '/');
 }

 $host = $_SERVER['HTTP_HOST'] ?? '';
 if (!preg_match('/\A(?:localhost|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*|\[[0-9a-f:]+\])(?::([0-9]{1,5}))?\z/i', $host, $matches)) {
  throw new RuntimeException('The request host is not valid. Configure SITE_URL with the public application URL.');
 }
 if (isset($matches[1]) && ((int)$matches[1] < 1 || (int)$matches[1] > 65535)) throw new RuntimeException('The request host contains an invalid port.');
 $scheme = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' ? 'https' : 'http';
 return $scheme.'://'.$host.$APP_BASE;
}
function socialLinks(string $class): void {
 $links = [
  ['WhatsApp','WA','https://wa.me/'.WA],
  ['Facebook','f','https://www.facebook.com/profile.php?id=100068382845674'],
  ['Instagram','IG','https://www.instagram.com/rwandanzizagroupltd'],
  ['TikTok','♪','https://www.tiktok.com/@rwandanzizagroupltd'],
 ];
 echo '<div class="'.e($class).'" aria-label="'.e(t('social')).'">';
 foreach ($links as [$name,$mark,$url]) echo '<a class="social-link" href="'.e($url).'" target="_blank" rel="noopener noreferrer" aria-label="'.e($name).'" title="'.e($name).'"><span class="social-mark" aria-hidden="true">'.e($mark).'</span><span class="social-name">'.e($name).'</span></a>';
 echo '</div>';
}
function cartReturnUrl(string $url): string {
 $parts = parse_url($url);
 if (!is_array($parts) || !isset($parts['path'])) return '';
 parse_str($parts['query'] ?? '', $query);
 $query['cart'] = '1';
 return $parts['path'].'?'.http_build_query($query).(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
}
function productPhotos(PDO $pdo, int $productId, ?string $primaryImage = null): array {
 $statement = $pdo->prepare('SELECT image FROM product_images WHERE product_id=? ORDER BY sort_order,id');
 $statement->execute([$productId]);
 $images = array_column($statement->fetchAll(), 'image');
 if ($primaryImage !== null && $primaryImage !== '' && !in_array($primaryImage, $images, true)) array_unshift($images, $primaryImage);
 return array_values(array_filter(array_unique($images), static fn(string $image): bool =>
  basename($image) === $image && is_file(__DIR__.'/uploads/'.$image)
 ));
}
function categories(PDO $pdo): array { return $pdo->query('SELECT * FROM categories WHERE active=1 ORDER BY sort_order,name_en')->fetchAll(); }
function productCard(array $r, bool $popularCard = false): void {
 $returnUrl = cartReturnUrl($_SERVER['REQUEST_URI'] ?? ($GLOBALS['APP_BASE'].'/index.php'));
 ?>
 <div class="<?=$popularCard?'popular-grid-item':'product-grid-item'?> reveal">
  <article class="<?=$popularCard?'popular-card':'card card-p product-card'?>">
   <a class="product-card-image-link<?=$popularCard?' popular-card-image-link':''?>" href="<?=e(productUrl($r))?>" aria-label="<?=e(t('details'))?>: <?=e(pname($r))?>">
    <img src="<?=!empty($r['image'])?$GLOBALS['APP_BASE'].'/uploads/'.e($r['image']):'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"><rect width="4" height="4" fill="#eceef0"/></svg>')?>" alt="<?=e(pname($r))?>" loading="lazy">
   </a>
   <div class="<?=$popularCard?'popular-card-body':'product-card-body p-3 d-flex flex-column gap-2'?>">
    <?php if(!$popularCard):?><small class="product-card-category"><?=e($GLOBALS['L']==='rw'&&$r['category_rw']?$r['category_rw']:($r['category_en']??''))?></small><?php endif?>
    <a class="<?=$popularCard?'popular-card-title':'product-card-title'?>" href="<?=e(productUrl($r))?>"><?=e(pname($r))?></a>
    <div class="<?=$popularCard?'popular-card-price':'product-card-price'?>"><?=money($r['price'])?></div>
    <?php if($popularCard):?><small class="popular-card-category"><?=e($GLOBALS['L']==='rw'&&$r['category_rw']?$r['category_rw']:($r['category_en']??''))?></small><?php endif?>
    <?php if(!$popularCard):?><a class="product-card-details" href="<?=e(productUrl($r))?>"><?=e(t('details'))?> →</a><?php endif?>
    <?php if($r['stock']>0):?>
     <form method="post" action="<?=$GLOBALS['APP_BASE']?>/cart.php" class="<?=$popularCard?'popular-card-actions':'product-card-actions'?>">
      <input type="hidden" name="a" value="add">
      <input type="hidden" name="id" value="<?=$r['id']?>">
      <input type="hidden" name="return" value="<?=e($returnUrl)?>">
      <input type="number" name="qty" value="1" min="1" max="<?=$r['stock']?>" class="form-control form-control-sm" aria-label="<?=e(t('qty'))?>">
      <button class="btn btn-saf btn-sm flex-grow-1" name="intent" value="cart"><?=e(t('add'))?></button>
      <button class="btn btn-outline-dark btn-sm flex-grow-1" name="intent" value="order"><?=e(t('orderNow'))?></button>
     </form>
    <?php else:?>
     <span class="badge text-bg-secondary align-self-start<?=$popularCard?' popular-card-soldout':''?>"><?=e(t('soldout'))?></span>
    <?php endif?>
   </div>
  </article>
 </div>
 <?php
}
function cartItems(PDO $pdo): array {
 $cart=$_SESSION['cart']??[]; if(!$cart)return [];
 $ids=array_values(array_filter(array_map('intval',array_keys($cart)))); if(!$ids)return [];
 $st=$pdo->prepare('SELECT p.*,c.name_en category_en,c.name_rw category_rw FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$st->execute($ids);$out=[];
 foreach($st as $r){$r['qty']=min((int)$cart[$r['id']],(int)$r['stock']);if($r['qty']>0)$out[]=$r;}return $out;
}
function cartDrawer(array $items, int $count, int $subtotal): void {
 global $APP_BASE;
 $requestUri = $_SERVER['REQUEST_URI'] ?? ($APP_BASE.'/index.php');
 $returnUrl = cartReturnUrl($requestUri);
 ?>
 <div class="cart-backdrop" id="cartBackdrop" hidden></div>
 <aside class="cart-drawer<?=$items?' cart-drawer-filled':''?>" id="cartDrawer" role="dialog" aria-modal="true" aria-label="<?=e(t('cart'))?>" aria-hidden="true" inert>
  <div class="cart-drawer-head"><div><small class="text-secondary text-uppercase">TSAPER SHOP</small><h2 class="h4 mb-0"><?=e(t('cart'))?> <span class="small text-secondary">(<?=$count?>)</span></h2></div><button class="cart-close" type="button" data-cart-close aria-label="<?=e(t('close'))?>">×</button></div>
  <?php if(!$items):?><div class="cart-drawer-empty"><p class="text-secondary"><?=e(t('empty'))?></p><a class="btn btn-saf" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('continue'))?></a></div><?php else:?>
  <div class="cart-drawer-items"><?php foreach($items as $item):?><article class="cart-drawer-item">
   <?php if(!empty($item['image'])):?><img src="<?=$APP_BASE?>/uploads/<?=e($item['image'])?>" alt="<?=e(pname($item))?>"><?php else:?><div class="cart-drawer-placeholder" aria-hidden="true">R</div><?php endif?>
   <div class="cart-drawer-info"><div class="fw-semibold"><?=e(pname($item))?></div><small class="text-secondary"><?=money($item['price'])?> <?=e(t('each'))?></small>
    <form method="post" action="<?=$APP_BASE?>/cart.php" class="d-flex align-items-center gap-2 mt-2"><input type="hidden" name="a" value="set"><input type="hidden" name="id" value="<?=$item['id']?>"><input type="hidden" name="return" value="<?=e($returnUrl)?>"><label class="visually-hidden" for="drawer-qty-<?=$item['id']?>"><?=e(t('qty'))?></label><input id="drawer-qty-<?=$item['id']?>" class="form-control form-control-sm" type="number" name="qty" min="1" max="<?=$item['stock']?>" value="<?=$item['qty']?>" aria-label="<?=e(t('qty'))?>"><button class="btn btn-outline-dark btn-sm" type="submit"><?=e(t('update'))?></button>
    </form>
   </div><div class="text-end"><strong class="text-nowrap"><?=money($item['price']*$item['qty'])?></strong><form method="post" action="<?=$APP_BASE?>/cart.php" class="mt-2"><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?=$item['id']?>"><input type="hidden" name="return" value="<?=e($returnUrl)?>"><button class="btn btn-link text-danger p-0 small" type="submit"><?=e(t('remove'))?></button></form></div>
  </article><?php endforeach?></div>
  <div class="cart-drawer-summary"><div class="d-flex justify-content-between mb-2"><span><?=e(t('subtotal'))?></span><span><?=money($subtotal)?></span></div><div class="d-flex justify-content-between mb-3"><span><?=e(t('delivery'))?></span><span><?=money(DELIVERY_FEE)?></span></div><div class="d-flex justify-content-between fw-bold border-top pt-3 mb-3"><span><?=e(t('pay'))?></span><span><?=money($subtotal+DELIVERY_FEE)?></span></div><a class="btn btn-saf btn-lg w-100" href="<?=$APP_BASE?>/checkout.php"><?=e(t('complete'))?></a><a class="btn btn-outline-dark btn-lg w-100 cart-drawer-continue" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('continue'))?></a></div>
  <?php endif?>
 </aside>
 <?php
}
function head(string $title, ?string $description = null, ?string $canonicalPath = null): void {
 global $L,$pdo,$APP_BASE;$items=cartItems($pdo);$n=array_sum(array_column($items,'qty'));$subtotal=array_sum(array_map(fn($r)=>(int)$r['price']*(int)$r['qty'],$items));$langUrl=fn($l)=>'?'.http_build_query(array_merge($_GET,['lang'=>$l]));$navCategories=categories($pdo);$currentCategory=(int)($_GET['c']??0);$currentSlug=(string)($_GET['slug']??'');$isCatalogPage=in_array(basename($_SERVER['PHP_SELF']??''),['index.php','all-products.php'],true);foreach($navCategories as $category)if($category['slug']===$currentSlug)$currentCategory=(int)$category['id'];
 $buyer = currentBuyer();
 $pageScript = basename($_SERVER['PHP_SELF'] ?? '');
 if ($canonicalPath === null) {
  switch ($pageScript) {
   case 'index.php': $canonicalPath = '/'; break;
   case 'all-products.php': $canonicalPath = '/all-products'; break;
   case 'buying-guide.php': $canonicalPath = '/buying-guide.php'; break;
   case 'contact.php': $canonicalPath = '/contact.php'; break;
  }
 }
 $defaultDescription = 'Shop clothing, cosmetics, and beauty products at TSAPER SHOP, located in NYAGATARE Near Bus Park. Quality fashion and beauty finds with delivery across Rwanda.';
 $description = trim($description ?? '') !== '' ? trim($description) : $defaultDescription;
 $canonicalUrl = null;
 $structuredDataJson = null;
 if ($canonicalPath !== null) {
  $siteRoot = rtrim(siteBaseUrl(), '/').'/';
  $canonicalUrl = rtrim($siteRoot, '/').($canonicalPath === '/' ? '/' : $canonicalPath);
  $structuredData = [
   '@context' => 'https://schema.org',
   '@graph' => [
    [
     '@type' => 'Organization',
     '@id' => $siteRoot.'#organization',
     'name' => 'TSAPER SHOP',
     'url' => $siteRoot,
     'logo' => ['@type' => 'ImageObject', 'url' => $siteRoot.'logo.svg'],
     'sameAs' => [
      'https://www.facebook.com/profile.php?id=100068382845674',
      'https://www.instagram.com/rwandanzizagroupltd',
      'https://www.tiktok.com/@rwandanzizagroupltd',
     ],
    ],
    [
     '@type' => 'WebSite',
     '@id' => $siteRoot.'#website',
     'url' => $siteRoot,
     'name' => 'TSAPER SHOP',
     'publisher' => ['@id' => $siteRoot.'#organization'],
     'inLanguage' => $L === 'rw' ? 'rw' : 'en',
    ],
   ],
  ];
  $structuredDataJson = json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  if ($structuredDataJson === false) throw new RuntimeException('Unable to encode public site structured data: '.json_last_error_msg());
 }
 ?><!doctype html><html lang="<?=$L?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#0F5A54"><meta name="description" content="<?=e($description)?>"><meta name="keywords" content="TSAPER SHOP, Nyagatare shop, Near Bus Park, Rwanda online shopping, clothing Rwanda, fashion Rwanda, cosmetics Rwanda, beauty products, Nyagatare delivery, imyenda, ibikoresho by’ubwiza"><?php if($canonicalUrl !== null):?><link rel="canonical" href="<?=e($canonicalUrl)?>"><meta property="og:type" content="website"><meta property="og:title" content="<?=e($title)?> | TSAPER SHOP"><meta property="og:description" content="<?=e($description)?>"><meta property="og:url" content="<?=e($canonicalUrl)?>"><script type="application/ld+json"><?=$structuredDataJson?></script><?php else:?><meta name="robots" content="noindex,follow"><?php endif?><title><?=e($title)?> | TSAPER SHOP</title>
 <link rel="icon" type="image/svg+xml" href="<?=$APP_BASE?>/logo.svg"><link rel="apple-touch-icon" href="<?=$APP_BASE?>/logo.png">
 <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet"><link href="<?=$APP_BASE?>/site.css?v=5" rel="stylesheet">
 <style>:root{--ink:#153B38;--green:#0F5A54;--mint:#EAF4F0;--cream:#FFF8F0;--accent:#F0784B;--bs-body-font-family:'DM Sans',sans-serif}body{background:var(--cream);color:var(--ink)}a{color:inherit}.nav-glow{background:var(--green);color:#fff}.nav-glow a{color:inherit;text-decoration:none}.brand{font-weight:700;font-size:1.3rem;letter-spacing:.06em}.brand b{color:var(--accent)}.hero{position:relative;overflow:hidden;color:white;background:linear-gradient(110deg,rgba(18,54,51,.97),rgba(15,90,84,.88)),radial-gradient(ellipse at 82% 38%,#F0784B,transparent 45%);padding:clamp(2rem,4vw,3.2rem) 0;border-radius:0 0 1.5rem 1.5rem}.hero:after{content:'';position:absolute;width:26rem;height:26rem;border:1px solid #ffffff33;border-radius:50%;right:7%;top:-45%;animation:orbit 17s linear infinite;box-shadow:0 0 0 2rem #ffffff08,0 0 0 5rem #ffffff06;pointer-events:none}.hero-inner{position:relative;z-index:1}.hero h1{font:700 clamp(2.3rem,5vw,4rem)/1.04 'Playfair Display',serif;max-width:13ch;letter-spacing:-.04em}.hero p{max-width:38ch}.hero-kicker{text-transform:uppercase;letter-spacing:.2em;font-size:.76rem;color:#FFB08D}.hero-search{padding:1.1rem;border:1px solid #ffffff2b;background:#ffffff12;border-radius:1rem;backdrop-filter:blur(8px)}.hero-search label{font-size:.86rem;color:#f4ead9}.btn-saf{background:var(--accent);color:#153B38;font-weight:700;border:0}.btn-saf:hover{background:#FF9B71;color:#153B38;transform:translateY(-1px)}.pill a{padding:.5rem 1.1rem;border-radius:2rem;border:1px solid #cdd1d5;text-decoration:none;margin-right:.35rem;font-weight:600;display:inline-block;margin-bottom:.45rem;background:white;transition:.2s}.pill a.on,.pill a:hover{background:var(--green);border-color:var(--green);color:#fff}.card-p{border:0;border-radius:1.1rem;overflow:hidden;background:#fff;box-shadow:0 4px 20px #153B380a;height:100%;transition:transform .25s,box-shadow .25s}.card-p:hover{transform:translateY(-5px);box-shadow:0 14px 32px #153B3818}.card-p img{aspect-ratio:1/1;object-fit:cover;width:100%;background:#eceef0}.section-title{font:700 clamp(1.6rem,4vw,2.25rem) 'Playfair Display',serif}.badge-n{position:relative}.badge-n span{position:absolute;top:-8px;right:-12px;background:var(--accent);color:var(--ink);border-radius:50%;font-size:.7rem;min-width:20px;height:20px;display:grid;place-items:center;font-weight:800}.admin-link{font-size:.82rem;opacity:.8}.reveal{animation:rise .65s both}.reveal:nth-child(2){animation-delay:.08s}.reveal:nth-child(3){animation-delay:.16s}.reveal:nth-child(4){animation-delay:.24s}.cart-backdrop{position:fixed;inset:0;z-index:1040;background:#171c21a6;opacity:0;transition:opacity .22s}.cart-backdrop:not([hidden]){opacity:1}.cart-drawer{position:fixed;z-index:1041;inset:0 0 0 auto;width:min(100%,460px);background:#fff;box-shadow:-15px 0 45px #0002;display:flex;flex-direction:column;padding:1.35rem;transform:translateX(105%);transition:transform .25s ease}.cart-drawer.is-open{transform:translateX(0)}.cart-drawer-head{display:flex;justify-content:space-between;align-items:center;padding-bottom:1rem;border-bottom:1px solid #e7e8ea}.cart-close{width:40px;height:40px;border:0;border-radius:50%;background:#f0f1f2;color:var(--ink);font-size:1.7rem;line-height:1}.cart-drawer-items{overflow:auto;flex:1}.cart-drawer-item{display:flex;align-items:flex-start;gap:.8rem;padding:1rem 0;border-bottom:1px solid #e7e8ea}.cart-drawer-item>img{width:64px;height:70px;object-fit:cover;border-radius:.55rem;background:#eceef0}.cart-drawer-info{min-width:0;flex:1}.cart-drawer-info input{width:68px}.cart-drawer-summary{padding-top:1rem;border-top:1px solid #e7e8ea}.cart-drawer-empty{display:grid;align-content:center;justify-items:center;text-align:center;gap:.5rem;flex:1;padding:2rem}.cart-open{background:transparent;border:0;color:inherit;padding:0;font:inherit}.reveal{animation:rise .65s both}@keyframes rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}@keyframes orbit{to{transform:rotate(360deg)}}@media(max-width:575.98px){.cart-drawer{padding:1rem}.hero h1{max-width:12ch}}@media(prefers-reduced-motion:reduce){*,*:before,*:after{animation-duration:.01ms!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}:focus-visible{outline:3px solid var(--accent);outline-offset:3px}body.cart-locked{overflow:hidden}</style></head><body>
 <?php if($isCatalogPage && basename($_SERVER['PHP_SELF']??'')==='index.php' && !isset($_GET['cart'])):?><div class="site-intro" aria-hidden="true" hidden><div class="site-intro-mark"><img class="site-intro-logo" src="<?=$APP_BASE?>/logo.svg" alt="" width="220" height="220"></div><span class="site-intro-name">TSAPER SHOP</span><span class="site-intro-tagline">STYLE · BEAUTY · LUXURY</span></div><?php endif?>
 <header class="site-header">
  <nav class="nav-glow site-nav py-3" aria-label="<?=e(t('shop'))?>">
   <div class="container site-nav-inner">
    <a class="brand site-brand" href="<?=$APP_BASE?>/index.php"><img class="site-brand-logo" src="<?=$APP_BASE?>/logo.svg" alt="" width="54" height="54"><span>TSAPER SHOP<b>.</b></span></a>
    <div class="site-nav-links"><a href="<?=$APP_BASE?>/index.php#collection"><?=e(t('shop'))?></a><a href="<?=$APP_BASE?>/buying-guide.php"><?=e(t('guide'))?></a><a class="site-nav-contact" href="<?=$APP_BASE?>/contact.php"><?=e(t('contact'))?></a></div>
    <div class="site-nav-actions">
     <span class="language-switch"><a href="<?=$langUrl('en')?>" class="<?=$L==='en'?'fw-bold text-warning':''?>" lang="en">EN</a><span aria-hidden="true">/</span><a href="<?=$langUrl('rw')?>" class="<?=$L==='rw'?'fw-bold text-warning':''?>" lang="rw">RW</a></span>
     <a class="small fw-semibold" href="<?=$APP_BASE?>/buyer.php"><?=e($buyer ? t('buyerAccount') : t('buyerSignIn'))?></a>
     <a class="badge-n cart-open" href="<?=$APP_BASE?>/cart.php" aria-label="<?=e(t('cart'))?>" aria-controls="cartDrawer" aria-expanded="false" data-cart-open><?=e(t('cart'))?><?php if($n):?><span><?=$n?></span><?php endif?></a>
    </div>
   </div>
  </nav>
  <nav class="category-nav" aria-label="<?=e(t('categoryNav'))?>">
   <div class="container category-nav-inner">
    <span class="category-nav-label"><?=e(t('categoryNav'))?></span>
    <div class="category-nav-links">
     <a class="category-nav-link<?=$isCatalogPage&&$currentCategory===0?' is-active':''?>" href="<?=$APP_BASE?>/all-products"<?=$isCatalogPage&&$currentCategory===0?' aria-current="page"':''?>><?=e(t('all'))?></a>
     <?php foreach($navCategories as $category):?>     <a class="category-nav-link<?=$isCatalogPage&&$currentCategory===(int)$category['id']?' is-active':''?>" href="<?=$APP_BASE?>/category/<?=rawurlencode($category['slug'])?>#collection"<?=$isCatalogPage&&$currentCategory===(int)$category['id']?' aria-current="page"':''?>><?=e($L==='rw'&&!empty($category['name_rw'])?$category['name_rw']:$category['name_en'])?></a><?php endforeach?>
    </div>
   </div>
  </nav>
 </header>
 <?php cartDrawer($items,$n,$subtotal);
}
function foot(): void {
 global $APP_BASE, $L;
 ?>
 <footer class="site-footer"><div class="container"><div class="footer-main"><div class="footer-brand"><a class="brand site-brand footer-logo" href="<?=$APP_BASE?>/index.php"><img class="site-brand-logo" src="<?=$APP_BASE?>/logo.svg" alt="" width="54" height="54"><span>TSAPER SHOP<b>.</b></span></a><p><?= $L === 'en' ? str_replace('delivered', '<a class="footer-admin-link" href="'.e($APP_BASE).'/admin/index.php">delivered</a>', e(t('footerTagline'))) : e(t('footerTagline')) ?></p><p><?=e(t('shopLocationTitle'))?>: <?=e(t('shopLocation'))?></p></div><div class="footer-column"><h2><?=e(t('shop'))?></h2><a href="<?=$APP_BASE?>/index.php#collection"><?=e(t('shop'))?></a><a href="<?=$APP_BASE?>/buying-guide.php"><?=e(t('guide'))?></a><a href="<?=$APP_BASE?>/cart.php"><?=e(t('cart'))?></a><a href="<?=$APP_BASE?>/contact.php"><?=e(t('contact'))?></a></div><div class="footer-column"><h2><?=e(t('connect'))?></h2><?php socialLinks('social-links footer-social-links'); ?></div></div><div class="footer-bottom"><span>© <?=date('Y')?> TSAPER SHOP · <?=e(t('footerTagline'))?></span><span>Developed by <a href="https://cypadi.com" target="_blank" rel="noopener noreferrer">Cypadi Ltd</a></span><span class="footer-language"><a href="?lang=en" lang="en">English</a><a href="?lang=rw" lang="rw">Kinyarwanda</a></span></div></div></footer>
 <script>(function(){const intro=document.querySelector(".site-intro");if(intro){try{if(sessionStorage.getItem("rwandanziza-intro-seen")){intro.remove()}else{sessionStorage.setItem("rwandanziza-intro-seen","1");if(matchMedia("(prefers-reduced-motion: reduce)").matches){intro.remove()}else{intro.hidden=false;requestAnimationFrame(function(){intro.classList.add("is-visible")});window.setTimeout(function(){intro.classList.add("is-exiting");window.setTimeout(function(){intro.remove()},450)},1150)}}}catch(error){console.error("Unable to show the logo intro:",error);intro.remove()}}const drawer=document.getElementById("cartDrawer");const backdrop=document.getElementById("cartBackdrop");const openButton=document.querySelector("[data-cart-open]");if(!drawer||!backdrop)return;function open(){drawer.inert=false;drawer.classList.add("is-open");drawer.setAttribute("aria-hidden","false");backdrop.hidden=false;document.body.classList.add("cart-locked");if(openButton)openButton.setAttribute("aria-expanded","true");const close=drawer.querySelector("[data-cart-close]");if(close)close.focus()}function close(){drawer.classList.remove("is-open");drawer.setAttribute("aria-hidden","true");drawer.inert=true;backdrop.hidden=true;document.body.classList.remove("cart-locked");if(openButton){openButton.setAttribute("aria-expanded","false");openButton.focus()}}if(openButton)openButton.addEventListener("click",function(event){event.preventDefault();open()});drawer.querySelector("[data-cart-close]").addEventListener("click",close);backdrop.addEventListener("click",close);document.addEventListener("keydown",function(event){if(event.key==="Escape"&&drawer.classList.contains("is-open"))close()});if(new URLSearchParams(window.location.search).get("cart")==="1")open()})();</script></body></html>
 <?php
}

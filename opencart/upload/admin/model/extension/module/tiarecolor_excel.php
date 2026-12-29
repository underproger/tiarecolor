<?php
/**
 * Tiarecolor — товари в Excel: вивантаження всіх товарів у XLSX і завантаження назад (оновлення й нові товари).
 * Сторінка: Каталог → «Товари в Excel» (extension/module/tiarecolor/excel).
 *
 * Правила завантаження:
 *   - рядок шукається за ID; без ID — за штрихкодом, «Моделлю» чи артикулом, далі за назвою й брендом; не знайдено — створюється новий товар;
 *   - рядки з однаковою назвою і різними «Відтінками» — окремі товари («Фарба X 7.4», «Фарба X 7.43»): на сторінці кожного видно всі відтінки.
 *     Спільні тексти, розділи й фото досить вказати в першому рядку; штрихкод, закупівля й залишок у кожного свої;
 *   - «Ціна закупівлі, EUR» → ціни в гривні за курсом і націнкою (system/library/tiarecolor/units.php); поки курсу немає — товар без ціни;
 *   - «Опис», «Основні переваги», «Активні компоненти», «Професійна порада» складаються в один опис товару;
 *   - порожня клітинка — значення не змінюється; «Ціна майстра» / «Акційна ціна» = 0 — ціну прибрано;
 *   - змінюється лише те, що відрізняється від поточного (акція з датами лишається, якщо ціну не міняли);
 *   - заголовки шукаються в перших 15 рядках і розуміються в різних написах (українською, російською, англійською) — підходять і таблиці постачальників;
 *   - фото — шлях у папці image/, посилання, назва файлу з архіву фото або картинка в клітинці; кілька фото — через «;», перше головне;
 *   - режим «лише перевірити» нічого не записує, а показує, що було б змінено.
 */
require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/xlsx.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');

class ModelExtensionModuleTiarecolorExcel extends Model {
	/* колонки: ключ → заголовок у файлі; ширина колонки в Excel */
	public static $columns = array(
		'id'          => array('ID', 7),
		'model'       => array('Модель', 16),
		'sku'         => array('Артикул (SKU)', 14),
		'ean'         => array('Штрихкод', 15),
		'name'        => array('Назва', 48),
		'shade'       => array('Відтінок', 14),
		'brand'       => array('Бренд', 14),
		'line'        => array('Лінійка', 22),
		'categories'  => array('Категорії', 36),
		'price'       => array('Ціна', 10),
		'master'      => array('Ціна майстра', 13),
		'special'     => array('Акційна ціна', 12),
		'rrp'         => array('Рекомендована ціна', 13),
		'purchase'    => array('Ціна закупівлі, EUR', 13),
		'quantity'    => array('Кількість', 10),
		'status'      => array('Статус', 8),
		'tags'        => array('Теги', 30),
		'image'       => array('Фото', 40),
		'shade_image' => array('Фото відтінку', 30),
		'seo'         => array('SEO-адреса', 30),
		'description' => array('Опис', 60),
		'lead'        => array('Короткий опис', 40),
		'usage'       => array('Спосіб застосування', 50),
		'ingredients' => array('Склад INCI', 50),
		'variant'     => array("Група об'ємів", 18)
	);

	// колонки, які є лише в таблицях постачальників: з них складаються назва й опис
	private static $parts = array('volume' => "Об'єм", 'benefits' => 'Основні переваги', 'actives' => 'Активні компоненти', 'advice' => 'Професійна порада');

	// тексти вкладок товару (admin/controller/extension/tiarecolor/product.php)
	private static $tabs = array('lead', 'usage', 'ingredients');

	// теги меню «Готові рішення» → як про це пишуть у назві чи описі засобу для догляду
	private static $hair = array(
		'фарбоване волосся'     => 'фарбован(ого|е|ому|им)\b|після фарбування',
		'освітлене волосся'     => 'освітлен(ого|е|ому|им)\b|блонд|антижовт|anti-?yellow|no yellow',
		'сухе волосся'          => 'сух(ого|е|ому)\b',
		'пошкоджене волосся'    => 'пошкоджен|ламк|ослаблен',
		'тонке волосся'         => 'тонк(ого|е|ому)\b',
		'кучеряве волосся'      => "кучеряв|в'юнк",
		'жирна шкіра голови'    => 'жирн(ої|а|ого|е) (шкір|волосс)',
		'чутлива шкіра голови'  => 'чутлив(ої|а|у) шкір',
		'проти лупи'            => 'луп(и|а|ою|у)\b',
		'проти випадіння'       => 'випад(інн|анн|ає)'
	);
	private static $effects = array(
		'антижовтий'             => 'антижовт|жовтизн|anti-?yellow|no yellow',
		'холодні відтінки'       => 'холодн(их|і|ий) (відтін|блонд)|антижовт|no yellow',
		'відновлення'            => 'відновл|реконстр|регенер',
		"об'єм"                  => "об'єм(у|ний|ом)?\b",
		'глибоке очищення'       => 'глибок(ого|е) очищ|детокс|detox|хелат',
		'захист кольору'         => 'захист(у|ний)? кольор|збережен\w+ кольор|фарбован(ого|е)\b',
		'після кератину'         => 'після кератин',
		'блиск'                  => 'блиск|сяйв|ілюмін',
		'проти мідних відтінків' => 'мідних відтін|no orange'
	);
	// ті самі ознаки → характеристика «Тип волосся» (за нею працює фільтр каталогу)
	private static $hair_types = array('фарбоване волосся' => 'Фарбоване', 'освітлене волосся' => 'Освітлене / блонд', 'сухе волосся' => 'Сухе', 'пошкоджене волосся' => 'Пошкоджене', 'тонке волосся' => 'Тонке', 'кучеряве волосся' => 'Кучеряве');

	// інші написи в заголовках, які теж розуміємо
	private static $aliases = array(
		'idтовару' => 'id', 'productid' => 'id', 'код' => 'id',
		'model' => 'model', 'модель' => 'model',
		'артикул' => 'sku', 'sku' => 'sku', 'артикулsku' => 'sku',
		'назва' => 'name', 'назватовару' => 'name', 'name' => 'name',
		'бренд' => 'brand', 'виробник' => 'brand', 'manufacturer' => 'brand',
		'категорії' => 'categories', 'категорія' => 'categories', 'category' => 'categories',
		'ціна' => 'price', 'роздрібнаціна' => 'price', 'price' => 'price',
		'цінамайстра' => 'master', 'спецціна' => 'master',
		'акційнаціна' => 'special', 'акція' => 'special', 'special' => 'special',
		'рекомендованаціна' => 'rrp', 'ррц' => 'rrp', 'рекомендованаціанапродажу' => 'rrp', 'рекомендованаціанапродаж' => 'rrp',
		'кількість' => 'quantity', 'залишок' => 'quantity', 'quantity' => 'quantity',
		'статус' => 'status', 'status' => 'status',
		'теги' => 'tags', 'tags' => 'tags',
		'фото' => 'image', 'зображення' => 'image', 'image' => 'image',
		'seoадреса' => 'seo', 'seo' => 'seo', 'seourl' => 'seo', 'чпу' => 'seo',
		'опис' => 'description', 'description' => 'description',
		// написи з таблиць постачальників (зокрема російською)
		'кодтовару' => 'sku', 'артикултовару' => 'sku', 'артикулпостачальника' => 'sku', 'кодтовара' => 'sku', 'артикултовара' => 'sku', 'vendorcode' => 'sku', 'ref' => 'sku', 'reference' => 'sku', 'cod' => 'sku',
		'штрихкод' => 'ean', 'штрихкодean' => 'ean', 'штрихкодтовару' => 'ean', 'штрихкодтовара' => 'ean', 'ean' => 'ean', 'ean13' => 'ean', 'eanкод' => 'ean', 'barcode' => 'ean',
		'відтінок' => 'shade', 'оттенок' => 'shade', 'тон' => 'shade', 'колір' => 'shade', 'цвет' => 'shade', 'shade' => 'shade', 'номертону' => 'shade',
		'лінійка' => 'line', 'линейка' => 'line', 'серія' => 'line', 'серия' => 'line', 'line' => 'line', 'series' => 'line',
		'закупівляeur' => 'purchase', 'закупкаeur' => 'purchase', 'ценазакупкиeur' => 'purchase', 'закупочнаяценаeur' => 'purchase', 'закупівельнацінаeur' => 'purchase', 'цінаeur' => 'purchase', 'ценаeur' => 'purchase', 'priceeur' => 'purchase',
		'основніпереваги' => 'benefits', 'переваги' => 'benefits', 'основныепреимущества' => 'benefits', 'преимущества' => 'benefits',
		'активнікомпоненти' => 'actives', 'активныекомпоненты' => 'actives', 'активніінгредієнти' => 'actives', 'активныеингредиенты' => 'actives',
		'професійнапорада' => 'advice', 'порадатехнолога' => 'advice', 'порада' => 'advice', 'профессиональныйсовет' => 'advice', 'совет' => 'advice',
		'файлфото' => 'image', 'файлфотографії' => 'image', 'фотовідтінку' => 'shade_image',
		'повнийскладinci' => 'ingredients', 'полныйсоставinci' => 'ingredients', 'составinci' => 'ingredients',
		'найменування' => 'name', 'найменуваннятовару' => 'name', 'наименование' => 'name', 'наименованиетовара' => 'name', 'название' => 'name', 'названиетовара' => 'name', 'назвапродукту' => 'name', 'назваукр' => 'name', 'назваукраїнською' => 'name', 'повнаназва' => 'name', 'productname' => 'name', 'title' => 'name',
		'торговамарка' => 'brand', 'марка' => 'brand', 'производитель' => 'brand', 'brand' => 'brand', 'vendor' => 'brand', 'тм' => 'brand',
		'категорія1' => 'categories', 'розділ' => 'categories', 'категория' => 'categories', 'категории' => 'categories', 'раздел' => 'categories', 'група' => 'categories', 'групатоварів' => 'categories', 'підкатегорія' => 'categories',
		'цена' => 'price', 'цінагрн' => 'price', 'цінауah' => 'price', 'роздріб' => 'price', 'розница' => 'price', 'розничнаяцена' => 'price', 'роздрібнацінагрн' => 'price', 'цінароздрібна' => 'price', 'цінароздріб' => 'price',
		'цінадлямайстра' => 'master', 'цінадлямайстрів' => 'master', 'ценамастера' => 'master', 'ценадлямастера' => 'master', 'ценадлямастеров' => 'master', 'цінамайстрагрн' => 'master', 'майстер' => 'master', 'майстри' => 'master', 'опт' => 'master', 'оптоваціна' => 'master', 'оптоваяцена' => 'master', 'цінаопт' => 'master',
		'цінаакційна' => 'special', 'ціназізнижкою' => 'special', 'ціназзнижкою' => 'special', 'акционнаяцена' => 'special', 'ценасоскидкой' => 'special', 'sale' => 'special',
		'рекомендованацінагрн' => 'rrp', 'рекомендованароздрібнаціна' => 'rrp', 'рекомендованнаяцена' => 'rrp', 'рекомендуемаяцена' => 'rrp', 'рррц' => 'rrp',
		'количество' => 'quantity', 'остаток' => 'quantity', 'остатки' => 'quantity', 'наявність' => 'quantity', 'наличие' => 'quantity', 'кстьшт' => 'quantity', 'stock' => 'quantity', 'qty' => 'quantity',
		'активний' => 'status', 'тег' => 'tags', 'ключовіслова' => 'tags',
		'фотографія' => 'image', 'фотографії' => 'image', 'фототовару' => 'image', 'посиланнянафото' => 'image', 'ссылканафото' => 'image', 'изображение' => 'image', 'изображения' => 'image', 'картинка' => 'image', 'зображеннятовару' => 'image', 'images' => 'image', 'photo' => 'image', 'головнефото' => 'image',
		'описание' => 'description', 'описаниетовара' => 'description', 'опистовару' => 'description', 'повнийопис' => 'description', 'полноеописание' => 'description', 'описпродукту' => 'description', 'описукр' => 'description',
		'короткоеописание' => 'lead', 'анонс' => 'lead', 'shortdescription' => 'lead',
		'застосування' => 'usage', 'способприменения' => 'usage', 'применение' => 'usage', 'спосібвикористання' => 'usage', 'використання' => 'usage', 'howtouse' => 'usage',
		'склад' => 'ingredients', 'inci' => 'ingredients', 'складінсі' => 'ingredients', 'состав' => 'ingredients', 'ингредиенты' => 'ingredients', 'інгредієнти' => 'ingredients', 'ingredients' => 'ingredients',
		'групаобємів' => 'variant', 'групаобєму' => 'variant', 'variant' => 'variant',
		'обєм' => 'volume', 'обєммл' => 'volume', 'объем' => 'volume', 'объём' => 'volume', 'объеммл' => 'volume', 'фасування' => 'volume', 'фасовка' => 'volume', 'volume' => 'volume', 'вага' => 'volume', 'розмір' => 'volume'
	);

	private $lang;
	private $paths = null;      // category_id → «Догляд > Шампуні»
	private $brands = null;     // назва в нижньому регістрі → manufacturer_id
	private $settings;
	private $titles = array();  // рядок заголовків файлу
	private $photos = array();  // посилання на фото → збережений файл (одне фото в кількох рядках качаємо один раз)
	private $units = null;
	private $used = array();    // товари, які вже є в цьому файлі: product_id → рядок
	private $options = array();
	private $missing = array(); // назви фото, яких ще немає на сайті

	private function headTitles($i) {
		return isset($this->titles[$i]) ? $this->titles[$i] : '';
	}

	/* Поля теми в товарі (вкладки «Склад INCI», «Спосіб застосування»…) */
	private function productFields() {
		static $fields = null;

		if ($fields === null) {
			require_once(DIR_APPLICATION . 'controller/extension/tiarecolor/product.php');
			$fields = new ControllerExtensionTiarecolorProduct($this->registry);
			$this->load->model('extension/module/tiarecolor');
			$this->model_extension_module_tiarecolor->productTable();
		}

		return $fields;
	}

	public function __construct($registry) {
		parent::__construct($registry);
		$this->lang = (int)$this->config->get('config_language_id');
	}

	/* Статус, який сайт покаже, коли товар закінчиться: «Немає в наявності» */
	private function outOfStock() {
		static $id = null;

		if ($id === null) {
			$row = $this->db->query("SELECT stock_status_id FROM `" . DB_PREFIX . "stock_status` WHERE language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY (name LIKE 'Немає%') DESC, stock_status_id LIMIT 1")->row;
			$id = $row ? (int)$row['stock_status_id'] : 0;
		}

		return $id;
	}

	public function units() {
		if ($this->units === null) {
			$this->units = new TiarecolorUnits($this->registry);
			$this->units->table();
			$this->load->model('extension/module/tiarecolor');
			$this->model_extension_module_tiarecolor->productTable();
		}

		return $this->units;
	}

	/** Перерахувати ціни всіх товарів із закупівлею: array(changed, same, manual, none) */
	public function reprice($force = false) {
		$groups = $this->groups();
		$out = $this->units()->repriceAll($groups['master'], $force);

		if ($out['changed']) {
			$this->flush();
		}

		return $out;
	}

	private function flush() {
		foreach (array('product', 'seopro', 'manufacturer', 'category') as $cache) {
			$this->cache->delete($cache);
		}
	}

	private function groups() {
		if ($this->settings === null) {
			$this->load->model('extension/module/tiarecolor');
			$raw = $this->model_extension_module_tiarecolor->getSettings();
			$this->settings = TiarecolorSettings::upgrade(is_array($raw) ? $raw : array());
		}

		return array('retail' => (int)$this->config->get('config_customer_group_id'), 'master' => (int)$this->settings['master_group_id']);
	}

	/* ====================================================================== Вивантаження */
	public function export($file) {
		$groups = $this->groups();
		$header = array();
		$widths = array();

		foreach (self::$columns as $column) {
			$header[] = $column[0];
			$widths[] = $column[1];
		}

		$rows = array($header);
		$rrp = $this->rrpTable() ? $this->column("SELECT product_id, rrp FROM `" . DB_PREFIX . "tiarecolor_product`") : array();
		$variants = $this->rrpTable() ? $this->column("SELECT product_id, variant FROM `" . DB_PREFIX . "tiarecolor_product`") : array();
		$names = $this->rrpTable() ? $this->column("SELECT product_id, shade FROM `" . DB_PREFIX . "tiarecolor_product` WHERE shade <> ''") : array();
		$tabs = $this->productFields()->getTabs();
		$shades = $this->units()->shades();
		$units = array();
		$lines = array();
		$images = array();

		foreach ($this->db->query("SELECT product_id, ean, purchase, image FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE option_value_id = '0'")->rows as $row) {
			$units[(int)$row['product_id']] = $row;
		}

		foreach ($this->db->query("SELECT pa.product_id, pa.text FROM `" . DB_PREFIX . "product_attribute` pa JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = pa.language_id) WHERE pa.language_id = '" . $this->lang . "' AND ad.name LIKE 'Лінійка%'")->rows as $row) {
			$lines[(int)$row['product_id']] = $row['text'];
		}

		foreach ($this->db->query("SELECT product_id, image FROM `" . DB_PREFIX . "product_image` WHERE image <> '' ORDER BY sort_order, product_image_id")->rows as $row) {
			$images[(int)$row['product_id']][] = $row['image'];
		}

		$seo = $this->column("SELECT SUBSTRING(query, 12) AS id, keyword FROM `" . DB_PREFIX . "seo_url` WHERE query LIKE 'product_id=%' AND store_id = '0' AND language_id = '" . $this->lang . "'");
		$master = $this->specials($groups['master']);
		$special = $groups['retail'] != $groups['master'] ? $this->specials($groups['retail']) : array();
		$cats = array();

		foreach ($this->db->query("SELECT product_id, category_id, main_category FROM `" . DB_PREFIX . "product_to_category` ORDER BY main_category DESC, category_id")->rows as $row) {
			$path = $this->path($row['category_id']);

			if ($path !== '') {
				$cats[$row['product_id']][] = $path;
			}
		}

		$query = $this->db->query("SELECT p.product_id, p.model, p.sku, p.ean, p.price, p.quantity, p.status, p.image, m.name AS brand, pd.name, pd.tag, pd.description FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) ORDER BY p.product_id");

		foreach ($query->rows as $p) {
			$id = (int)$p['product_id'];
			$photos = array_filter(array_merge(array((string)$p['image']), isset($images[$id]) ? $images[$id] : array()), 'strlen');
			$line = array(
				'id'          => $id,
				'model'       => $this->plain($p['model']),
				'sku'         => $this->plain($p['sku']),
				'ean'         => $p['ean'] !== '' ? $this->plain($p['ean']) : (isset($units[$id]) ? $units[$id]['ean'] : ''),
				'name'        => $this->plain($p['name']),
				'shade'       => isset($names[$id]) ? $this->plain($names[$id]) : '',
				'brand'       => $this->plain($p['brand']),
				'line'        => isset($lines[$id]) ? $this->plain($lines[$id]) : '',
				'categories'  => isset($cats[$id]) ? implode('; ', $cats[$id]) : '',
				'price'       => $this->number($p['price']),
				'master'      => isset($master[$id]) ? $this->number($master[$id]) : '',
				'special'     => isset($special[$id]) ? $this->number($special[$id]) : '',
				'rrp'         => isset($rrp[$id]) && (float)$rrp[$id] > 0 ? $this->number($rrp[$id]) : '',
				'purchase'    => isset($units[$id]) && (float)$units[$id]['purchase'] > 0 ? $this->number($units[$id]['purchase']) : '',
				'quantity'    => (int)$p['quantity'],
				'status'      => (int)$p['status'],
				'tags'        => $this->plain($p['tag']),
				'image'       => implode('; ', $photos),
				'shade_image' => isset($names[$id]) && isset($units[$id]) && $units[$id]['image'] !== (string)$p['image'] ? $units[$id]['image'] : '',
				'seo'         => isset($seo[$id]) ? $seo[$id] : '',
				'description' => $this->plain($p['description']),
				'lead'        => isset($tabs[$id]['lead']) ? $this->plain($tabs[$id]['lead']) : '',
				'usage'       => isset($tabs[$id]['usage']) ? $this->plain($tabs[$id]['usage']) : '',
				'ingredients' => isset($tabs[$id]['ingredients']) ? $this->plain($tabs[$id]['ingredients']) : '',
				'variant'     => isset($variants[$id]) ? $this->plain($variants[$id]) : ''
			);

			// відтінки, додані в адмінці опцією одного товару, — рядок на кожен; спільні дані лише в першому
			$lines_of = array($line);

			if (!empty($shades[$id])) {
				$lines_of = array();

				foreach ($shades[$id] as $n => $shade) {
					$own = array(
						'shade'       => $this->plain($shade['name']),
						'ean'         => (string)$shade['ean'],
						'price'       => $this->number((float)$p['price'] + ($shade['price_prefix'] == '-' ? -1 : 1) * (float)$shade['price']),
						'purchase'    => (float)$shade['purchase'] > 0 ? $this->number($shade['purchase']) : '',
						'quantity'    => (int)$shade['quantity'],
						'shade_image' => (string)$shade['image']
					);
					$lines_of[] = $own + ($n ? array('id' => $id, 'name' => $line['name']) : $line);
				}
			}

			foreach ($lines_of as $line) {
				$cells = array();

				foreach (self::$columns as $key => $column) {
					$cells[] = isset($line[$key]) ? $line[$key] : '';
				}

				$rows[] = $cells;
			}
		}

		// числові колонки — справжніми числами
		$numeric = array_keys(array_intersect(array_keys(self::$columns), array('id', 'price', 'master', 'special', 'rrp', 'purchase', 'quantity', 'status')));
		TiarecolorXlsx::write($file, 'Товари', $rows, $widths, $numeric);

		return count($rows) - 1;
	}

	/* ====================================================================== Завантаження */
	/** $options: quantity — залишок нових товарів, якщо колонки «Кількість» немає; fresh — позначати нові товари як «Новинка» */
	public function import($rows, $dry = false, $options = array()) {
		$this->options = $options + array('quantity' => 0, 'fresh' => true);
		$this->used = $this->missing = array();
		$report = array('updated' => 0, 'created' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => array(), 'warnings' => array(), 'dry' => (bool)$dry, 'rows' => 0, 'products' => 0, 'shades' => 0, 'new' => array(), 'no_price' => 0, 'no_ean' => array(), 'touched' => array());

		if (!$rows) {
			$report['errors'][] = array('row' => 0, 'text' => 'Файл порожній.');

			return $report;
		}

		// рядок заголовків — той із перших 15, де впізнано найбільше колонок (над таблицею може бути назва чи примітка)
		$head_row = 0;
		$map = array();
		$unknown = array();

		foreach (array_slice($rows, 0, 15, true) as $index => $row) {
			$found = array();
			$other = array();

			foreach ((array)$row as $i => $title) {
				$key = $this->headerKey($title);

				if ($key && !in_array($key, $found, true)) {
					$found[$i] = $key;
				} elseif (trim((string)$title) !== '') {
					$other[] = trim(preg_replace('/\s+/u', ' ', (string)$title));
				}
			}

			if (count($found) > count($map)) {
				$map = $found;
				$head_row = $index;
				$unknown = $other;
				$this->titles = (array)$row;
			}
		}

		$rows = array_filter($rows, function ($index) use ($head_row) {
			return $index > $head_row;
		}, ARRAY_FILTER_USE_KEY);

		if (!array_intersect($map, array('id', 'model', 'ean', 'name'))) {
			$report['errors'][] = array('row' => $head_row + 1, 'text' => 'Не знайдено рядка із заголовками колонок (потрібні хоча б «ID» або «Артикул» і «Назва»). Візьміть за основу файл, вивантажений тут.');

			return $report;
		}

		// що впізнано — у звіт: одразу видно, чи правильно зрозуміли чужу таблицю
		$report['columns'] = array();

		foreach ($map as $i => $key) {
			$report['columns'][] = trim(preg_replace('/\s+/u', ' ', (string)$this->headTitles($i))) . ' → ' . (isset(self::$parts[$key]) ? self::$parts[$key] : self::$columns[$key][0]);
		}

		$report['unknown'] = $unknown;

		$groups = $this->groups();
		$this->units();

		foreach ($this->split($this->records($rows, $map, $report)) as $record) {
			$report['products']++;

			try {
				$result = $this->importRow($record['cells'], $record['shades'], $groups, $dry, $record['line'], $report);
				$report[$result]++;
				$report['shades'] += $record['shades'] ? count($record['shades']) : (!empty($record['cells']['shade']) ? 1 : 0);
			} catch (Exception $e) {
				$report['skipped']++;
				$report['errors'][] = array('row' => $record['line'], 'text' => $e->getMessage());
			}
		}

		// однакові зауваження — одним рядком
		if ($report['no_ean']) {
			$report['warnings'][] = array('row' => 0, 'text' => 'Без штрихкоду — ' . count($report['no_ean']) . ' (рядки ' . $this->rowList($report['no_ean']) . '). Такі товари впізнаються за назвою: не перейменовуйте їх, поки не впишете штрихкод.');
		}

		if ($report['no_price']) {
			$report['warnings'][] = array('row' => 0, 'text' => 'Без ціни в гривні — ' . $report['no_price'] . '. На сайті ці товари без ціни. Впишіть курс і націнку в блоці «Ціни із закупівлі» — ціни порахуються самі.');
		}

		if ($this->missing) {
			$names = array_keys($this->missing);
			$report['warnings'][] = array('row' => 0, 'text' => 'Фото, яких ще немає на сайті, — ' . count($names) . ': ' . implode('; ', array_slice($names, 0, 5)) . (count($names) > 5 ? '; …' : '') . '. Завантажте ці файли в блоці «Фото товарів» — вони самі стануть до своїх товарів.');
		}

		if (!$dry && ($report['updated'] || $report['created'])) {
			// усі товари, а не лише змінені: «Сухе, Пошкоджене» з форми товару — це теж два значення фільтра
			$this->units()->filters(array_keys($this->column("SELECT product_id, product_id AS id FROM `" . DB_PREFIX . "product`")));
			$this->flush();
		}

		return $report;
	}

	private function rowList($rows) {
		return implode(', ', array_slice($rows, 0, 15)) . (count($rows) > 15 ? ' …' : '');
	}

	/*
	 * Рядки файлу → товари. Рядки одного товару з різними відтінками збираються разом: спільні тексти беруться з першого рядка,
	 * де вони є. Рядок, у якому заповнено лише тексти, — продовження опису попереднього товару.
	 */
	private function records($rows, $map, &$report) {
		$texts = array('description', 'benefits', 'actives', 'usage', 'advice', 'ingredients');
		$list = array();
		$known = array();
		$eans = array();
		$last = null;

		foreach ($rows as $index => $row) {
			$line = $index + 1;
			$cells = array();

			foreach ($map as $i => $key) {
				$cells[$key] = isset($row[$i]) ? trim(str_replace(array("\r\n", "\r", "\xe2\x80\x8b", "\xef\xbb\xbf"), array("\n", "\n", '', ''), (string)$row[$i])) : '';
			}

			$filled = array_keys(array_filter($cells, 'strlen'));

			if (!$filled) {
				continue;
			}

			if ($last !== null && !array_diff($filled, $texts)) {
				foreach ($filled as $key) {
					$list[$last]['cells'][$key] = trim($list[$last]['cells'][$key] . "\n" . $cells[$key]);
				}

				continue;
			}

			$report['rows']++;

			if (isset($cells['ean'])) {
				$cells['ean'] = preg_replace('/\.0+$|\s+/', '', $cells['ean']);

				if ($cells['ean'] !== '' && isset($eans[$cells['ean']])) {
					$report['warnings'][] = array('row' => $line, 'text' => 'Штрихкод ' . $cells['ean'] . ' уже є в рядку ' . $eans[$cells['ean']] . ' — «' . $cells['name'] . (isset($cells['shade']) && $cells['shade'] !== '' ? ', ' . $cells['shade'] : '') . '» завантажено без штрихкоду. Виправте його в таблиці.');
					$cells['ean'] = '';
				} elseif ($cells['ean'] !== '') {
					$eans[$cells['ean']] = $line;
				} elseif (empty($cells['id'])) {
					$report['no_ean'][] = $line;
				}
			}

			if (isset($cells['volume']) && $cells['name'] !== '') {
				list($cells['name'], $cells['volume']) = $this->nameVolume($cells['name'], $cells['volume']);
			}

			if (!isset($cells['shade']) || $cells['shade'] === '') {
				$list[] = array('line' => $line, 'cells' => $cells, 'shades' => array());
				$last = count($list) - 1;

				continue;
			}

			$shade = array('line' => $line, 'name' => trim(preg_replace('/\s+/u', ' ', $cells['shade'])), 'cells' => $cells);

			foreach (array('ean', 'purchase', 'price', 'quantity', 'image', 'shade_image') as $key) {
				$shade[$key] = isset($cells[$key]) ? $cells[$key] : '';
			}

			$group = !empty($cells['id']) ? 'id ' . $cells['id'] : TiarecolorUnits::key(implode(' | ', array(isset($cells['brand']) ? $cells['brand'] : '', $cells['name'], isset($cells['volume']) ? $cells['volume'] : '')));

			if (!isset($known[$group])) {
				$list[] = array('line' => $line, 'cells' => $cells, 'shades' => array($shade));
				$known[$group] = $last = count($list) - 1;

				continue;
			}

			$last = $known[$group];

			foreach ($list[$last]['shades'] as $other) {
				if (TiarecolorUnits::key($other['name']) === TiarecolorUnits::key($shade['name'])) {
					$report['warnings'][] = array('row' => $line, 'text' => 'Відтінок «' . $shade['name'] . '» товару «' . $cells['name'] . '» уже є в рядку ' . $other['line'] . ' — рядок пропущено.');

					continue 2;
				}
			}

			foreach ($cells as $key => $value) {
				if ($value !== '' && $list[$last]['cells'][$key] === '') {
					$list[$last]['cells'][$key] = $value;
				}
			}

			$list[$last]['shades'][] = $shade;
		}

		return $list;
	}

	/*
	 * Кожен відтінок — окремий товар: рядки «Фарба X» з відтінками 7.4 і 7.43 → «Фарба X 7.4» і «Фарба X 7.43». Чого в рядку немає (опис, розділи, фото,
	 * ціна), береться з першого рядка, де воно є. Рядки з ID товару, якому відтінки додали опцією в адмінці, оновлюють саму опцію.
	 */
	private function split($records) {
		$own = array('id', 'model', 'sku', 'ean', 'seo', 'quantity', 'purchase', 'shade_image');
		$out = array();

		foreach ($records as $record) {
			$id = isset($record['cells']['id']) ? $record['cells']['id'] : '';

			if (!$record['shades'] || (ctype_digit($id) && $this->units()->shades((int)$id))) {
				$out[] = $record;

				continue;
			}

			foreach ($record['shades'] as $shade) {
				$cells = $shade['cells'];
				$cells['shade'] = $shade['name'];

				foreach ($record['cells'] as $key => $value) {
					if ($cells[$key] === '' && !in_array($key, $own, true)) {
						$cells[$key] = $value;
					}
				}

				// у файлі, вивантаженому з сайту, назва вже з відтінком
				if ($id === '') {
					$cells['name'] = TiarecolorUnits::shadeName($cells['name'], $shade['name']);
				}

				$out[] = array('line' => $shade['line'], 'cells' => $cells, 'shades' => array());
			}
		}

		return $out;
	}

	/* «Маска …, 1000 мл. REBIRTH» → «Маска … REBIRTH» і «1000 мл»: у назві на сайті об'єм завжди в кінці. У наборах («… 350 мл + … 100 мл») назва лишається */
	private function nameVolume($name, $volume) {
		$name = trim(preg_replace('/\s+/u', ' ', $name));
		$volume = $this->volumeText($volume);

		// набір «шампунь + маска по 100 мл»: об'єм — частина назви
		if (preg_match('/\sпо\s+\d+(?:[.,]\d+)?\s*(?:мл|л|гр|г|кг)\.?$/iu', $name)) {
			return array($name, '');
		}

		if (preg_match_all('/(?<![\p{L}\d.,])\d+(?:[.,]\d+)?\s*(?:мл|л|гр|г|кг|ml|kg|g)(?![\p{L}\d])\.*/iu', $name, $m) == 1) {
			$inside = $this->volumeText(rtrim($m[0][0], '.'));

			if ($volume === '' || $volume === $inside) {
				$name = preg_replace('/[\s,;(]*' . preg_quote($m[0][0], '/') . '\)?/u', ' ', $name, 1);
				$volume = $inside;
			}
		}

		return array(trim(preg_replace('/\s+/u', ' ', $name), ' ,.;'), $volume);
	}

	/* «500 гр» → «500 г», «100 ml» → «100 мл», «1000» → «1000 мл» */
	private function volumeText($text) {
		$text = trim(preg_replace('/\s+/u', ' ', $text), ' ,.;');

		if ($text !== '' && is_numeric(str_replace(',', '.', $text))) {
			return $text . ' мл';
		}

		return preg_replace(array('/(\d)\s*(?:мл|ml)\b/iu', '/(\d)\s*(?:гр|г|gr|g)\b\.?/iu', '/(\d)\s*(?:кг|kg)\b/iu', '/(\d)\s*[xх×*]\s*(\d)/iu'), array('$1 мл', '$1 г', '$1 кг', '$1 × $2'), $text);
	}

	/* Число з клітинки: «1 234,50», «1234.5 грн», «4,56 €»; порожньо — null */
	private function amount($raw, $label) {
		if ($raw === '') {
			return null;
		}

		$clean = str_replace(array(' ', "\xc2\xa0", 'грн', '₴', '€', 'eur', ','), array('', '', '', '', '', '', '.'), utf8_strtolower($raw));

		if (!is_numeric($clean) || (float)$clean < 0) {
			throw new Exception('«' . $label . '»: «' . $raw . '» — не число.');
		}

		return (float)$clean;
	}

	/** Один товар: 'updated' | 'created' | 'unchanged'; помилка — виняток (товар пропущено) */
	private function importRow($c, $shades, $groups, $dry, $line, &$report) {
		$get = function ($key) use (&$c) {
			return isset($c[$key]) ? $c[$key] : '';
		};
		$num = function ($key, $label) use ($get) {
			return $this->amount($get($key), $label);
		};

		// відтінки: ціна товару — найменша, залишок — сума, штрихкоди свої
		if ($shades) {
			$photos = array();

			foreach ($shades as $i => $shade) {
				foreach (array('price' => 'Ціна', 'purchase' => 'Ціна закупівлі', 'quantity' => 'Кількість') as $key => $label) {
					try {
						$shades[$i][$key] = $this->amount($shade[$key], $label);
					} catch (Exception $e) {
						throw new Exception('відтінок «' . $shade['name'] . '» (рядок ' . $shade['line'] . '): ' . $e->getMessage());
					}
				}

				if ($shade['image'] !== '') {
					$photos[$shade['image']] = true;
				}
			}

			$prices = array_filter(array_column($shades, 'price'), 'is_numeric');
			$c['price'] = $prices ? (string)min($prices) : '';
			$c['quantity'] = '';   // залишок товару — сума відтінків (units.php), коли котрийсь змінився
			$c['purchase'] = $c['ean'] = '';
		}

		$price = $num('price', 'Ціна');
		$master = $num('master', 'Ціна майстра');
		$special = $num('special', 'Акційна ціна');
		$rrp = $num('rrp', 'Рекомендована ціна');
		$quantity = $num('quantity', 'Кількість');
		$purchase = $num('purchase', 'Ціна закупівлі');
		$status = null;

		if ($get('status') !== '') {
			$s = utf8_strtolower($get('status'));

			if (in_array($s, array('1', 'так', 'увімк', 'увімкнено', 'yes', 'on', 'активний'), true)) {
				$status = 1;
			} elseif (in_array($s, array('0', 'ні', 'вимк', 'вимкнено', 'no', 'off', 'неактивний'), true)) {
				$status = 0;
			} else {
				throw new Exception('«Статус»: «' . $get('status') . '» — вкажіть 1 (показувати) або 0 (приховати).');
			}
		}

		// який товар
		$product = null;

		// рядок без відтінку, а на сайті цей штрихкод — уже відтінок спільної картки («Мікстон жовтий» → «Мікстон», відтінок «жовтий»):
		// оновлюємо лише сам відтінок, а назву, опис і розділи картки не чіпаємо
		$single = !$shades && $get('id') === '' && $get('ean') !== '' ? $this->units()->shadeOf($get('ean')) : null;

		if ($single) {
			$product = $this->product($single[0]);
			$shades = array(array('name' => $single[1], 'ean' => $get('ean'), 'purchase' => $purchase, 'quantity' => $quantity, 'price' => null, 'image' => $get('image'), 'shade_image' => '', 'line' => $line));
			$c = array();
			$price = $master = $special = $rrp = $quantity = $purchase = $status = null;
			$photos = array();
		} elseif ($get('id') !== '') {
			if (!ctype_digit($get('id'))) {
				throw new Exception('«ID»: «' . $get('id') . '» — має бути числом. Для нового товару лишіть ID порожнім.');
			}

			$product = $this->product((int)$get('id'));

			if (!$product) {
				throw new Exception('Товару з ID ' . $get('id') . ' немає на сайті. Для нового товару лишіть ID порожнім.');
			}
		} elseif ($get('model') !== '' && ($get('ean') === '' || !$this->units()->byEan($get('ean')))) {
			$found = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model = '" . $this->db->escape($this->enc($get('model'))) . "' LIMIT 2");

			if ($found->num_rows > 1) {
				throw new Exception('Модель «' . $get('model') . '» є в кількох товарах — вкажіть ID.');
			}

			if ($found->num_rows) {
				$product = $this->product((int)$found->row['product_id']);
			}
		}

		// об'єм окремою колонкою: дописується в назву («…, 350 мл») — за нею сайт поєднує об'єми одного товару
		$volume = $get('volume');

		if ($volume !== '' && $get('name') !== '' && utf8_strpos(utf8_strtolower(preg_replace('/\s+/u', '', $get('name'))), utf8_strtolower(preg_replace('/\s+/u', '', $volume))) === false) {
			$c['name'] = rtrim($get('name'), ' ,') . ', ' . $volume;
		}

		// відтінок — спершу за повною назвою («Фарба X 7.4, 100 мл»): штрихкоди сусідніх відтінків у таблицях бувають переплутані
		if (!$product && !$shades && $get('id') === '' && $get('model') === '' && $get('shade') !== '' && $get('name') !== '') {
			foreach ($this->byName($get('name'), $get('brand')) as $row) {
				$product = $this->product((int)$row['product_id']);
				$owner = $get('ean') !== '' && $row['ean'] !== '' && $row['ean'] !== $get('ean') ? $this->units()->byEan($get('ean')) : 0;

				// цей штрихкод на сайті вже в іншого товару — лишаємо, як на сайті
				if ($owner && $owner != (int)$row['product_id']) {
					$report['warnings'][] = array('row' => $line, 'text' => 'Штрихкод ' . $get('ean') . ' на сайті вже в іншого товару, тому «' . $get('name') . '» лишився зі своїм — ' . $row['ean'] . '. Перевірте таблицю.');
					$c['ean'] = '';
				}

				break;
			}
		}

		// за штрихкодом товару або будь-якого з його відтінків
		if (!$product && $get('id') === '') {
			foreach (array_filter(array_merge(array($get('ean')), array_column($shades, 'ean')), 'strlen') as $ean) {
				$found = $this->units()->byEan($ean);

				if ($found && !isset($this->used[$found])) {
					$product = $this->product($found);

					break;
				}
			}
		}

		// той самий товар у таблиці постачальника — за артикулом, якщо моделі немає
		if (!$product && $get('id') === '' && $get('model') === '' && $get('sku') !== '') {
			$found = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE sku = '" . $this->db->escape($this->enc($get('sku'))) . "' OR model = '" . $this->db->escape($this->enc($get('sku'))) . "' LIMIT 2");

			if ($found->num_rows > 1) {
				throw new Exception('Артикул «' . $get('sku') . '» є в кількох товарах — вкажіть ID.');
			}

			if ($found->num_rows) {
				$product = $this->product((int)$found->row['product_id']);
			}
		}

		// ні ID, ні коду не знайдено — за назвою й брендом (товар з іншим штрихкодом — це інший товар)
		if (!$product && $get('id') === '' && $get('model') === '' && $get('sku') === '' && $get('name') !== '') {
			foreach ($this->byName($get('name'), $get('brand')) as $row) {
				if ($get('ean') === '' || $row['ean'] === '' || $row['ean'] === $get('ean')) {
					$product = $this->product((int)$row['product_id']);

					break;
				}
			}
		}

		if ($product && !$single) {
			$this->used[(int)$product['product_id']] = $line;
		}

		$categories = $get('categories') !== '' ? $this->categories($get('categories'), $line, $report) : null;
		$image = null;
		$gallery = null;
		$photo = '';      // назва фото, якого ще немає: стане до товару, коли завантажать архів
		$title = $get('name') !== '' ? $get('name') : ($product ? $this->plain($product['name']) : 'photo');

		// фото відтінків: різні в кожному рядку (або колонка «Фото відтінку»); одне на всі рядки — фото товару
		if ($shades) {
			$each = count($photos) > 1;
			$first = '';

			foreach ($shades as $i => $shade) {
				$value = $shade['shade_image'] !== '' ? $shade['shade_image'] : ($each ? $shade['image'] : '');
				unset($shades[$i]['shade_image'], $shades[$i]['image']);

				if ($value !== '') {
					$path = $this->photo($value, $title . ' ' . $shade['name'], $dry, $shade['line'], $report);

					if ($path !== null) {
						$shades[$i]['image'] = $path;
						$first = $first === '' ? $path : $first;
					} elseif ($this->isPhotoName($value)) {
						$shades[$i]['photo'] = $value;
					}
				} elseif ($this->isPhotoName($shade['image'])) {
					$shades[$i]['photo'] = $shade['image'];
				}
			}

			if ($each) {
				$c['image'] = $first;
			}
		}

		if ($get('image') !== '') {
			$files = array();

			foreach (preg_split('/\s*[;\n]\s*|,\s*(?=https?:)/u', $get('image')) as $photo) {
				if (trim($photo) === '') {
					continue;
				}

				$path = $this->photo(trim($photo), $title, $dry, $line, $report);

				if ($path !== null) {
					$files[] = $path;
				} elseif (!$files && $this->isPhotoName(trim($photo))) {
					$photo = trim($photo);

					continue;
				}

				$photo = '';
			}

			if ($files) {
				$image = array_shift($files);
				$gallery = $files;
			}
		}

		// «Фото відтінку»: пасмо чи упаковка саме цього відтінку, коли «Фото» — спільне
		$own = null;

		if (!$shades && $get('shade_image') !== '') {
			$own = $this->photo($get('shade_image'), $title, $dry, $line, $report);

			if ($own === null && $photo === '' && $this->isPhotoName($get('shade_image'))) {
				$photo = $get('shade_image');
			}
		}

		$variant = $get('variant');
		$shade_name = !$shades ? $get('shade') : '';
		$tabs = array();
		$blocks = isset($c['benefits']) || isset($c['actives']) || isset($c['advice']);   // таблиця з описом по частинах
		$c['description'] = $this->compose($c, $blocks);

		if ($blocks && $get('usage') !== '') {
			$c['usage'] = implode("\n", $this->lines($get('usage')));
		}

		// короткий опис під назвою — перші речення опису, якщо свого ще немає
		if ($blocks && $get('lead') === '' && $get('description') !== '') {
			$saved = $product ? $this->productFields()->getTabs((int)$product['product_id']) : array();

			if (empty($saved['lead'])) {
				$c['lead'] = $this->leadOf($get('description'));
			}
		}

		foreach (self::$tabs as $key) {
			if ($get($key) !== '') {
				$tabs[$key] = $this->enc($get($key));
			}
		}

		// теги для «Готових рішень» і тип волосся — з назви й опису засобу для догляду
		$hair = array();

		if ($blocks && $get('tags') === '' && (!$product || trim($product['tag']) === '') && $this->isCare($get('categories'))) {
			list($tags, $hair) = $this->hints($get('name') . ' ' . $get('line'), $get('description'));
			$c['tags'] = implode(', ', $tags);
		}

		// характеристики: лінійка, об'єм, тип волосся
		$specs = array();

		if ($get('line') !== '') {
			$specs[] = array('лінійка', 'Лінійка', $get('line'));
		}

		if ($volume !== '') {
			$specs[] = preg_match('/^(.*\d)\s*мл$/u', $volume, $m) ? array("об'єм", "Об'єм, мл", trim(str_replace(' мл', '', $m[1]))) : (preg_match('/^(.*\d)\s*г$/u', $volume, $m) ? array('вага', 'Вага, г', $m[1]) : array("об'єм", "Об'єм, мл", $volume));
		}

		if ($hair) {
			$specs[] = array('тип волосся', 'Тип волосся', implode(', ', $hair));
		}

		$seo = null;

		if ($get('seo') !== '') {
			$seo = utf8_strtolower(trim($get('seo'), '/ '));

			if (!preg_match('/^[a-z0-9\-_]+$/', $seo)) {
				$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $get('seo') . '»: лише латиниця, цифри й дефіс — не змінено.');
				$seo = null;
			}
		}

		/* ---------- новий товар ---------- */
		if (!$product) {
			if ($get('name') === '') {
				throw new Exception('Новий товар без назви. Щоб оновити наявний — вкажіть його ID.');
			}

			$costs = array_filter(array_merge(array($purchase), array_column($shades, 'purchase')), 'is_numeric');

			if ($price === null && !$costs) {
				throw new Exception('Новий товар «' . $get('name') . '» без ціни.');
			}

			if ($price === null && !$this->units()->ready()) {
				$report['no_price']++;
			}

			$sku = $get('sku') !== '' ? $get('sku') : $get('ean');
			$model = $get('model') !== '' ? $get('model') : $sku;

			if ($model === '' && !isset($c['ean'])) {
				throw new Exception('Новий товар «' . $get('name') . '» без моделі (або артикула).');
			}

			if ($dry) {
				return 'created';
			}

			if ($model === '') {
				$model = $this->code($get('name'));
			}

			$stock = $quantity !== null ? (int)$quantity : (int)$this->options['quantity'];
			// «Новинка» — лише якщо попросили: при першому завантаженні каталогу позначка була б на всьому
			$added = $this->options['fresh'] ? 'NOW()' : "DATE_SUB(NOW(), INTERVAL " . ((int)$this->setting('new_days', 60) + 1) . " DAY)";

			$this->db->query("INSERT INTO `" . DB_PREFIX . "product` SET model = '" . $this->db->escape($this->enc(utf8_substr($model, 0, 64))) . "', sku = '" . $this->db->escape($this->enc(utf8_substr($sku, 0, 64))) . "', upc = '', ean = '" . $this->db->escape(utf8_substr($get('ean'), 0, 14)) . "', jan = '', isbn = '', mpn = '', location = '', quantity = '" . $stock . "', minimum = '1', subtract = '1', stock_status_id = '" . $this->outOfStock() . "', date_available = CURDATE(), manufacturer_id = '" . (int)($get('brand') !== '' ? $this->brand($get('brand')) : 0) . "', shipping = '1', price = '" . (float)$price . "', points = '0', weight = '0', weight_class_id = '" . (int)$this->config->get('config_weight_class_id') . "', length = '0', width = '0', height = '0', length_class_id = '" . (int)$this->config->get('config_length_class_id') . "', status = '" . ($status === null ? 1 : $status) . "', tax_class_id = '0', sort_order = '0', image = '" . $this->db->escape((string)$image) . "', noindex = '1', date_added = " . $added . ", date_modified = NOW()");
			$product_id = (int)$this->db->getLastId();
			$this->used[$product_id] = $line;

			$name = $this->enc($get('name'));

			foreach ($this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language`")->rows as $language) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_description` SET product_id = '" . $product_id . "', language_id = '" . (int)$language['language_id'] . "', name = '" . $this->db->escape($name) . "', description = '" . $this->db->escape($this->enc($get('description'))) . "', tag = '" . $this->db->escape($this->enc($get('tags'))) . "', meta_title = '" . $this->db->escape($name) . "', meta_description = '" . $this->db->escape($this->enc($this->cut($get('lead'), 160))) . "', meta_keyword = '', meta_h1 = ''");
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_to_store` SET product_id = '" . $product_id . "', store_id = '0'");

			if ($categories) {
				$this->setCategories($product_id, $categories);
			}

			$this->setSeo($product_id, $seo !== null ? $seo : ($shade_name !== '' ? TiarecolorUnits::shadeSlug($get('name'), $shade_name) : TiarecolorProse::slug($get('name'))), $line, $report, $seo === null);

			foreach (array(array($groups['master'], $master), array($groups['retail'], $special)) as $pair) {
				if ($pair[1] > 0 && $pair[0]) {
					$this->setSpecial($product_id, $pair[0], $pair[1]);
				}
			}

			if ($rrp !== null || $variant !== '' || $shade_name !== '') {
				$this->extra($product_id, $rrp, $variant !== '' ? $variant : null, $shade_name !== '' ? $shade_name : null);
			}

			if ($tabs) {
				$this->productFields()->saveTabs($product_id, array($this->lang => $tabs));
			}

			if ($gallery) {
				$this->setGallery($product_id, $gallery);
			}

			$this->saveUnits($product_id, $shades, $get('ean'), $purchase, $photo, $price, $groups, $own);

			foreach ($specs as $spec) {
				$this->units()->attribute($product_id, $spec[0], $spec[1], $spec[2]);
			}

			$report['new'][] = array('product_id' => $product_id, 'name' => $get('name'));
			$report['touched'][] = $product_id;

			if (!$categories) {
				$report['warnings'][] = array('row' => $line, 'text' => 'Товар «' . $get('name') . '» (ID ' . $product_id . ') без категорії — додайте її, інакше його видно лише в пошуку.');
			}

			return 'created';
		}

		/* ---------- наявний товар: лише те, що змінилось ---------- */
		$id = (int)$product['product_id'];
		$set = array();
		$changes = 0;

		foreach (array('model' => 64, 'sku' => 64, 'ean' => 14) as $field => $max) {
			if ($get($field) !== '' && $this->plain($product[$field]) !== $get($field)) {
				$set[] = $field . " = '" . $this->db->escape($this->enc(utf8_substr($get($field), 0, $max))) . "'";
			}
		}

		if ($price !== null && abs($price - (float)$product['price']) > 0.0001) {
			$set[] = "price = '" . (float)$price . "'";
		}

		if ($quantity !== null && (int)$quantity !== (int)$product['quantity']) {
			$set[] = "quantity = '" . (int)$quantity . "'";
		}

		if ($status !== null && $status !== (int)$product['status']) {
			$set[] = "status = '" . $status . "'";
		}

		if ($image !== null && $image !== (string)$product['image']) {
			$set[] = "image = '" . $this->db->escape($image) . "'";
		}

		if ($get('brand') !== '' && !$this->sameBrand($this->plain($product['brand']), $get('brand'))) {
			$set[] = "manufacturer_id = '" . (int)($dry ? 0 : $this->brand($get('brand'))) . "'";
		}

		if ($set) {
			$changes++;

			if (!$dry) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET " . implode(', ', $set) . ", date_modified = NOW() WHERE product_id = '" . $id . "'");
			}
		}

		foreach ($specs as $spec) {
			$changes += $this->units()->attribute($id, $spec[0], $spec[1], $spec[2], $dry) ? 1 : 0;
		}

		if ($dry ? $this->unitsDiffer($id, $shades, $get('ean'), $purchase, $photo, $own) : $this->saveUnits($id, $shades, $get('ean'), $purchase, $photo, $price, $groups, $own)) {
			$changes++;
		}

		$desc = array();

		foreach (array('name' => 'name', 'tags' => 'tag', 'description' => 'description') as $key => $field) {
			if ($get($key) !== '' && !$this->same($product[$field], $get($key))) {
				$desc[] = $field . " = '" . $this->db->escape($this->enc($get($key))) . "'";
			}
		}

		if ($desc) {
			$changes++;

			if (!$dry) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET " . implode(', ', $desc) . " WHERE product_id = '" . $id . "' AND language_id = '" . $this->lang . "'");
			}
		}

		if ($categories !== null && $categories) {
			$current = array_map('intval', $this->column("SELECT category_id, category_id AS c FROM `" . DB_PREFIX . "product_to_category` WHERE product_id = '" . $id . "'"));
			$wanted = array_map('intval', $categories);
			sort($current);
			$sorted = $wanted;
			sort($sorted);

			if ($current !== $sorted) {
				$changes++;

				if (!$dry) {
					$this->setCategories($id, $wanted);
				}
			}
		}

		foreach (array(array($groups['master'], $master, 'Ціна майстра'), array($groups['retail'], $special, 'Акційна ціна')) as $pair) {
			if ($pair[1] === null || !$pair[0] || ($pair[0] == $groups['master'] && $pair[2] == 'Акційна ціна')) {
				continue;
			}

			$now = $this->specials($pair[0], $id);
			$now = isset($now[$id]) ? (float)$now[$id] : 0;

			if (abs($now - $pair[1]) > 0.0001) {
				$changes++;

				if (!$dry) {
					$this->setSpecial($id, $pair[0], $pair[1]);
				}
			}
		}

		if ($rrp !== null || $variant !== '' || $shade_name !== '') {
			$this->productFields();
			$now = $this->db->query("SELECT rrp, variant, shade FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . $id . "'")->row;
			$new_rrp = $rrp !== null && abs(($now ? (float)$now['rrp'] : 0) - $rrp) > 0.0001;
			$new_variant = $variant !== '' && ($now ? $this->plain($now['variant']) : '') !== $variant;
			$new_shade = $shade_name !== '' && ($now ? $this->plain($now['shade']) : '') !== $shade_name;

			if ($new_rrp || $new_variant || $new_shade) {
				$changes++;

				if (!$dry) {
					$this->extra($id, $new_rrp ? $rrp : null, $new_variant ? $variant : null, $new_shade ? $shade_name : null);
				}
			}
		}

		if ($tabs) {
			$now = $this->productFields()->getTabs($id);

			foreach ($tabs as $key => $text) {
				if ($this->same(isset($now[$key]) ? $now[$key] : '', $this->plain($text))) {
					unset($tabs[$key]);
				}
			}

			if ($tabs) {
				$changes++;

				if (!$dry) {
					$this->productFields()->saveTabs($id, array($this->lang => $tabs));
				}
			}
		}

		// додаткові фото міняються, лише якщо в клітинці їх кілька
		if ($gallery) {
			$now = array();

			foreach ($this->db->query("SELECT image FROM `" . DB_PREFIX . "product_image` WHERE product_id = '" . $id . "' ORDER BY sort_order, product_image_id")->rows as $row) {
				$now[] = $row['image'];
			}

			if ($now !== $gallery) {
				$changes++;

				if (!$dry) {
					$this->setGallery($id, $gallery);
				}
			}
		}

		if ($seo !== null) {
			$now = $this->db->query("SELECT keyword FROM `" . DB_PREFIX . "seo_url` WHERE query = 'product_id=" . $id . "' AND store_id = '0' AND language_id = '" . $this->lang . "'");

			if (!$now->num_rows || $now->row['keyword'] !== $seo) {
				if ($this->seoTaken($seo, $id)) {
					$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $seo . '» уже зайнята іншою сторінкою — не змінено.');
				} else {
					$changes++;

					if (!$dry) {
						$this->setSeo($id, $seo, $line, $report, false);
					}
				}
			}
		}

		if ($changes) {
			$report['touched'][] = $id;
		}

		return $changes ? 'updated' : 'unchanged';
	}

	/* ====================================================================== Тексти */
	/* Текст клітинки → рядки: перенос або довгий пропуск (замість Alt+Enter часто набирають пробіли) */
	private function lines($text) {
		$out = array();

		foreach (preg_split('/\n|\h{6,}/u', $text) as $line) {
			$line = trim(preg_replace('/\h+/u', ' ', $line));

			if ($line !== '' && !preg_match('/^[\p{P}\s]+$/u', $line)) {
				$out[] = $line;
			}
		}

		return $out;
	}

	private function paragraphs($text) {
		return implode("\n", array_map(function ($line) { return '<p>' . htmlspecialchars($line, ENT_NOQUOTES, 'UTF-8') . '</p>'; }, $this->lines($text)));
	}

	/* «Заголовок — пояснення» → жирний заголовок і текст; по пункту на рядок */
	private function bullets($text) {
		$items = array();

		foreach ($this->lines($text) as $line) {
			$line = htmlspecialchars(preg_replace('/^[•·*\-–—]\s*/u', '', $line), ENT_NOQUOTES, 'UTF-8');

			if (preg_match('/^(.{2,140}?)(?:\s*[—–]\s*|\s+-\s*)(\S.*)$/u', $line, $m)) {
				$line = '<b>' . $m[1] . '</b> — ' . $m[2];
			}

			$items[] = '<li>' . $line . '</li>';
		}

		return $items ? "<ul>\n" . implode("\n", $items) . "\n</ul>" : '';
	}

	/* Опис товару: звичайна колонка «Опис» або опис + переваги + компоненти + порада окремими колонками */
	private function compose($c, $blocks) {
		$text = isset($c['description']) ? $c['description'] : '';

		if (!$blocks) {
			return $text;
		}

		$html = array();

		if ($text !== '') {
			$html[] = preg_match('#<(?:p|ul|ol|li|h\d|div|br|table|strong|b)\b#i', $text) ? $text : $this->paragraphs($text);
		}

		foreach (array('benefits' => 'Основні переваги', 'actives' => 'Активні компоненти') as $key => $title) {
			$list = !empty($c[$key]) ? $this->bullets($c[$key]) : '';

			if ($list !== '') {
				$html[] = '<h3>' . $title . "</h3>\n" . $list;
			}
		}

		if (!empty($c['advice'])) {
			$html[] = "<h3>Професійна порада</h3>\n<blockquote>" . $this->paragraphs($c['advice']) . '</blockquote>';
		}

		return implode("\n", $html);
	}

	/* Перші речення опису, до 220 знаків */
	private function leadOf($html) {
		$html = preg_replace('#<h3>.*$#s', '', $html);
		$text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</p>', ' ', $html)), ENT_QUOTES, 'UTF-8')));
		$out = '';

		foreach (preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $text) as $sentence) {
			if ($out !== '' && utf8_strlen($out . ' ' . $sentence) > 220) {
				break;
			}

			$out = trim($out . ' ' . $sentence);

			if (utf8_strlen($out) > 110) {
				break;
			}
		}

		return $this->cut($out, 260);
	}

	private function cut($text, $max) {
		if (utf8_strlen($text) <= $max) {
			return $text;
		}

		$text = utf8_substr($text, 0, $max - 1);

		return rtrim(preg_replace('/\s+\S*$/u', '', $text), ' ,;:—-') . '…';
	}

	private function isCare($categories) {
		return !preg_match('/фарби для|окисник|освітлюючі|мікстон|барвник|plex|витратн|інструмент|одяг|технік|щітки/iu', $categories);
	}

	/* array(теги, типи волосся) */
	private function hints($name, $html) {
		$norm = function ($text) {
			return TiarecolorUnits::key(strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
		};
		$title = $norm($name);
		// лише сам опис: у перевагах і порадах згадують будь-яке волосся
		$about = $title . ' ' . $norm(preg_replace('#<h3>.*$#s', '', $html));
		$tags = array();
		$types = array();

		foreach (self::$hair as $tag => $pattern) {
			if (preg_match('/' . $pattern . '/iu', $about)) {
				$tags[] = $tag;

				if (isset(self::$hair_types[$tag])) {
					$types[] = self::$hair_types[$tag];
				}
			}
		}

		foreach (self::$effects as $tag => $pattern) {
			if (preg_match('/' . $pattern . '/iu', $title)) {
				$tags[] = $tag;
			}
		}

		return array($tags, $types);
	}

	/* Код моделі з назви — для товарів без штрихкоду й артикула */
	private function code($name) {
		$base = strtoupper(trim(substr(TiarecolorProse::slug($name), 0, 56), '-'));
		$code = $base !== '' ? $base : 'TC';

		for ($n = 2; $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` WHERE model = '" . $this->db->escape($code) . "' LIMIT 1")->num_rows; $n++) {
			$code = $base . '-' . $n;
		}

		return $code;
	}

	private function setting($key, $default) {
		$this->groups();

		return isset($this->settings[$key]) ? $this->settings[$key] : $default;
	}

	/* ====================================================================== Штрихкоди, закупівля, відтінки */
	/* true — щось змінилось. $price — ціна з файлу: якщо її вказано, із закупівлі не рахуємо */
	private function saveUnits($product_id, $shades, $ean, $purchase, $photo, $price, $groups, $own = null) {
		$units = $this->units();
		$changed = false;

		if ($shades) {
			$changed = $units->setShades($product_id, $shades, (int)$this->options['quantity']);
		} elseif ($ean !== '' || $purchase !== null || $photo !== '' || $own !== null) {
			$data = $own !== null ? array('image' => $own) : array();

			if ($ean !== '') {
				$data['ean'] = $ean;
			}

			if ($purchase !== null) {
				$data['purchase'] = $purchase;
			}

			if ($photo !== '') {
				$data['photo'] = $photo;
			}

			$changed = $units->save($product_id, 0, $data);
		}

		if ($price === null && $units->reprice($product_id, $groups['master']) == 'changed') {
			$changed = true;
		}

		return $changed;
	}

	/* Те саме без запису — для режиму «лише перевірити» */
	private function unitsDiffer($product_id, $shades, $ean, $purchase, $photo, $own = null) {
		if (!$shades) {
			$now = $this->units()->units($product_id);
			$now = isset($now[0]) ? $now[0] : array('ean' => '', 'purchase' => 0, 'photo' => '', 'image' => '');

			return ($own !== null && $now['image'] !== $own) || ($ean !== '' && $now['ean'] !== $ean) || ($purchase !== null && abs((float)$now['purchase'] - $purchase) > 0.00005) || ($photo !== '' && $now['photo'] !== $photo);
		}

		$now = array();
		$base = null;

		foreach ($this->units()->shades($product_id) as $row) {
			$now[TiarecolorUnits::key($row['name'])] = $row;
		}

		$prices = array_filter(array_column($shades, 'price'), 'is_numeric');
		$base = $prices ? min($prices) : 0;

		foreach ($shades as $shade) {
			$key = TiarecolorUnits::key($shade['name']);

			if (!isset($now[$key])) {
				return true;
			}

			$row = $now[$key];

			if (($shade['ean'] !== '' && $row['ean'] !== $shade['ean'])
				|| ($shade['purchase'] !== null && abs((float)$row['purchase'] - $shade['purchase']) > 0.00005)
				|| ($shade['quantity'] !== null && (int)$shade['quantity'] !== (int)$row['quantity'])
				|| ($shade['price'] !== null && abs((float)$row['price'] - ($shade['price'] - $base)) > 0.0001)
				|| (isset($shade['image']) && $shade['image'] !== $row['image'])
				|| (isset($shade['photo']) && $shade['photo'] !== $row['photo'])) {
				return true;
			}
		}

		return false;
	}

	/* Товари з точно такою назвою й тим самим брендом, яких ще не було в цьому файлі */
	private function byName($name, $brand) {
		$rows = $this->db->query("SELECT p.product_id, p.ean, m.name AS brand FROM `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) WHERE pd.name = '" . $this->db->escape($this->enc($name)) . "' ORDER BY p.product_id")->rows;

		return array_filter($rows, function ($row) use ($brand) {
			return !isset($this->used[(int)$row['product_id']]) && ($brand === '' || $this->sameBrand($this->plain($row['brand']), $brand));
		});
	}

	/* «Oyster» у таблиці — це «Oyster Cosmetics» на сайті */
	private function sameBrand($a, $b) {
		$a = TiarecolorUnits::key($a);
		$b = TiarecolorUnits::key($b);

		return $a === $b || ($a !== '' && $b !== '' && (strpos($a . ' ', $b . ' ') === 0 || strpos($b . ' ', $a . ' ') === 0));
	}

	/* ====================================================================== Допоміжне */
	/* Рекомендована ціна, група об'ємів і відтінок; null — не змінювати */
	private function extra($product_id, $rrp, $variant, $shade = null) {
		$this->productFields();
		$set = array();

		if ($rrp !== null) {
			$set[] = "rrp = '" . (float)$rrp . "'";
		}

		if ($variant !== null) {
			$set[] = "variant = '" . $this->db->escape($this->enc(utf8_substr($variant, 0, 64))) . "'";
		}

		if ($shade !== null) {
			$set[] = "shade = '" . $this->db->escape($this->enc(utf8_substr($shade, 0, 128))) . "'";
		}

		if ($set) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_product` SET product_id = '" . (int)$product_id . "', " . implode(', ', $set) . " ON DUPLICATE KEY UPDATE " . implode(', ', $set));
		}
	}

	private function setGallery($product_id, $files) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_image` WHERE product_id = '" . (int)$product_id . "'");

		foreach ($files as $i => $file) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_image` SET product_id = '" . (int)$product_id . "', image = '" . $this->db->escape($file) . "', sort_order = '" . (int)($i + 1) . "'");
		}
	}

	/* Назва файлу з архіву фото: не посилання, не шлях у image/ і не список */
	private function isPhotoName($value) {
		return $value !== '' && !$this->isAddress($value) && strpos($value, ';') === false && !preg_match('#^(?:catalog|data|image)/#i', $value);
	}

	private function isAddress($value) {
		return TiarecolorXlsx::isPicture($value) || preg_match('#^https?://#i', $value);
	}

	/* Фото: шлях у папці image/, картинка з клітинки або посилання (файл зберігається в catalog/tiarecolor/products/). null — фото немає */
	private function photo($value, $name, $dry, $line, &$report) {
		if (TiarecolorXlsx::isPicture($value)) {
			if ($dry) {
				return TiarecolorUnits::PHOTO_DIR . 'photo.webp';
			}

			$path = $this->units()->store(TiarecolorXlsx::picture($value), $name);

			if ($path === '') {
				$report['warnings'][] = array('row' => $line, 'text' => 'Картинку з клітинки не вдалося прочитати — фото не змінено.');
			}

			return $path === '' ? null : $path;
		}

		if (!preg_match('#^https?://#i', $value)) {
			$path = preg_replace('#^image/#', '', ltrim(str_replace('\\', '/', $value), '/'));

			if (strpos($path, '..') === false && is_file(DIR_IMAGE . $path)) {
				return $path;
			}

			if (!preg_match('#^(?:catalog|data)/#i', $path)) {
				$this->missing[$value] = true;   // назва файлу з архіву фото: стане на місце, коли архів завантажать
			} else {
				$report['warnings'][] = array('row' => $line, 'text' => 'Фото «' . $value . '» не знайдено в папці image/ — фото не змінено.');
			}

			return null;
		}

		// Google Диск: сторінка перегляду → сам файл (доступ «Усі, хто має посилання»)
		if (preg_match('#^https?://drive\.google\.com/(?:file/d/|open\?id=|uc\?.*?\bid=)([\w\-]{10,})#i', $value, $m)) {
			$value = 'https://drive.google.com/uc?export=download&id=' . $m[1];
		}

		if (isset($this->photos[$value])) {
			return $this->photos[$value];
		}

		// уже завантажене раніше за цим посиланням
		$mark = substr(md5($value), 0, 8);
		$dir = 'catalog/tiarecolor/products/';
		$slug = trim(substr(TiarecolorProse::slug($name), 0, 60), '-');
		$known = glob(DIR_IMAGE . $dir . '*-' . $mark . '.*');

		if ($known) {
			return $this->photos[$value] = $dir . basename($known[0]);
		}

		if ($dry) {
			return $this->photos[$value] = $dir . $slug . '-' . $mark . '.jpg';
		}

		$error = '';
		$file = $this->download($value, $error);

		if ($file === null) {
			$report['warnings'][] = array('row' => $line, 'text' => 'Фото ' . $value . ' не завантажено: ' . $error);

			return null;
		}

		$path = $this->units()->store($file, $name, $mark);

		if ($path === '') {
			$report['warnings'][] = array('row' => $line, 'text' => 'За посиланням ' . $value . ' — не фото (потрібне пряме посилання на JPG, PNG або WebP, відкрите для всіх).');

			return null;
		}

		return $this->photos[$value] = $path;
	}

	/* Файл за посиланням: лише http(s) із зовнішніх адрес, до 12 МБ */
	private function download($url, &$error) {
		for ($step = 0; $step < 4; $step++) {
			$host = (string)parse_url($url, PHP_URL_HOST);
			$ip = $host !== '' ? gethostbyname($host) : '';

			if (!preg_match('#^https?://#i', $url) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				$error = 'адреса недоступна.';

				return null;
			}

			$body = '';
			$port = parse_url($url, PHP_URL_PORT) ?: (stripos($url, 'https') === 0 ? 443 : 80);
			$curl = curl_init(preg_replace_callback('/[^\x21-\x7e]+/', function ($m) { return rawurlencode($m[0]); }, $url));
			curl_setopt_array($curl, array(
				CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'Mozilla/5.0 (Tiarecolor import)',
				CURLOPT_RESOLVE => array($host . ':' . $port . ':' . $ip),   // саме та адреса, яку перевірили
				CURLOPT_WRITEFUNCTION => function ($handle, $part) use (&$body) {
					$body .= $part;

					return strlen($body) > 12582912 ? 0 : strlen($part);
				}
			));
			$ok = curl_exec($curl);
			$code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
			$next = (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL);
			curl_close($curl);

			if ($code >= 300 && $code < 400 && $next !== '') {
				$url = $next;

				continue;
			}

			if (!$ok || $code != 200 || $body === '') {
				$error = strlen($body) > 12582912 ? 'файл більший за 12 МБ.' : 'сайт відповів ' . ($code ?: 'помилкою') . '.';

				return null;
			}

			return $body;
		}

		$error = 'забагато переадресацій.';

		return null;
	}

	private function product($product_id) {
		$query = $this->db->query("SELECT p.product_id, p.model, p.sku, p.ean, p.price, p.quantity, p.status, p.image, m.name AS brand, pd.name, pd.tag, pd.description FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id = '" . (int)$product_id . "'");

		return $query->num_rows ? $query->row : null;
	}

	// діюча спецціна групи (як у кошику: без дат або в межах дат, за пріоритетом)
	private function specials($group_id, $product_id = 0) {
		$out = array();
		$query = $this->db->query("SELECT product_id, price FROM `" . DB_PREFIX . "product_special` WHERE customer_group_id = '" . (int)$group_id . "'" . ($product_id ? " AND product_id = '" . (int)$product_id . "'" : '') . " AND (date_start = '0000-00-00' OR date_start <= CURDATE()) AND (date_end = '0000-00-00' OR date_end > CURDATE()) ORDER BY priority DESC, price DESC");

		foreach ($query->rows as $row) {
			$out[(int)$row['product_id']] = $row['price'];   // останній = найвищий пріоритет (1) і найнижча ціна
		}

		return $out;
	}

	// ціна групи: усі старі спецціни групи прибираються, нова — без дат (0 — лише прибрати)
	private function setSpecial($product_id, $group_id, $price) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_special` WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . (int)$group_id . "'");

		if ($price > 0) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_special` SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$group_id . "', priority = '1', price = '" . (float)$price . "', date_start = '0000-00-00', date_end = '0000-00-00'");
		}
	}

	private function setCategories($product_id, $ids) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_to_category` WHERE product_id = '" . (int)$product_id . "'");

		foreach (array_values(array_unique($ids)) as $i => $category_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_to_category` SET product_id = '" . (int)$product_id . "', category_id = '" . (int)$category_id . "', main_category = '" . ($i ? 0 : 1) . "'");
		}
	}

	private function setSeo($product_id, $keyword, $line, &$report, $auto) {
		$keyword = trim($keyword, '-');

		if ($keyword === '') {
			return;
		}

		if ($auto) {
			$base = $keyword;

			for ($n = 2; $this->seoTaken($keyword, $product_id); $n++) {
				$keyword = $base . '-' . $n;
			}
		} elseif ($this->seoTaken($keyword, $product_id)) {
			$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $keyword . '» уже зайнята — не змінено.');

			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE query = 'product_id=" . (int)$product_id . "' AND store_id = '0' AND language_id = '" . $this->lang . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET store_id = '0', language_id = '" . $this->lang . "', query = 'product_id=" . (int)$product_id . "', keyword = '" . $this->db->escape($keyword) . "'");
	}

	private function seoTaken($keyword, $product_id) {
		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE keyword = '" . $this->db->escape($keyword) . "' AND store_id = '0' AND query <> 'product_id=" . (int)$product_id . "' LIMIT 1")->num_rows;
	}

	// бренд за назвою; немає — створюється
	private function brand($name) {
		if ($this->brands === null) {
			$this->brands = array();

			foreach ($this->db->query("SELECT manufacturer_id, name FROM `" . DB_PREFIX . "manufacturer`")->rows as $row) {
				$this->brands[utf8_strtolower($this->plain($row['name']))] = (int)$row['manufacturer_id'];
			}
		}

		$key = utf8_strtolower($name);

		// «Oyster» → «Oyster Cosmetics», якщо такий бренд один
		if (!isset($this->brands[$key])) {
			$similar = array_filter(array_keys($this->brands), function ($known) use ($name) {
				return $this->sameBrand($known, $name);
			});

			if (count($similar) == 1) {
				$this->brands[$key] = $this->brands[reset($similar)];
			}
		}

		if (!isset($this->brands[$key])) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "manufacturer` SET name = '" . $this->db->escape($this->enc(utf8_substr($name, 0, 64))) . "', image = '', sort_order = '" . (count($this->brands) + 1) . "'");
			$id = (int)$this->db->getLastId();

			// без рядка з описом ocStore не показує бренд на сайті
			if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "manufacturer_description'")->num_rows) {
				foreach ($this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language`")->rows as $language) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "manufacturer_description` SET manufacturer_id = '" . $id . "', language_id = '" . (int)$language['language_id'] . "', description = '', description3 = '', meta_description = '" . $this->db->escape($this->enc($name . ': оригінальна професійна косметика для волосся в Tiarecolor. Доставка по Україні, спецціни для майстрів.')) . "', meta_keyword = '', meta_title = '" . $this->db->escape($this->enc($name)) . "', meta_h1 = ''");
				}
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "manufacturer_to_store` SET manufacturer_id = '" . $id . "', store_id = '0'");
			$slug = TiarecolorProse::slug($name);

			if ($slug !== '' && !$this->seoTaken($slug, 0)) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET store_id = '0', language_id = '" . $this->lang . "', query = 'manufacturer_id=" . $id . "', keyword = '" . $this->db->escape($slug) . "'");
			}

			$this->brands[$key] = $id;
		}

		return $this->brands[$key];
	}

	// «Догляд > Шампуні; Фарбування» → id; невідомі — попередження. Шлях може починатись не з верхнього розділу:
	// «Спеціальні продукти → Хелатне миття» — це «Для майстрів > Спеціальні продукти > Хелатне миття»
	private function categories($cell, $line, &$report) {
		$this->path(0);
		$byPath = array();
		$byName = array();
		$arrows = function ($text) {
			return TiarecolorUnits::key(preg_replace('#\s*(?:→|›|»|->|>|/)\s*#u', ' > ', $text));
		};

		foreach ($this->paths as $id => $path) {
			$path = $arrows($path);
			$byPath[$path] = $id;
			$byName[$path][] = $id;

			while (($at = strpos($path, ' > ')) !== false) {
				$path = substr($path, $at + 3);
				$byName[$path][] = $id;
			}
		}

		$ids = array();
		$cells = array_filter(array_map('trim', preg_split('/[;\n]+/u', $cell)), 'strlen');

		foreach ($cells as $item) {
			$key = $arrows($item);

			if (isset($byPath[$key])) {
				$ids[] = $byPath[$key];
			} elseif (isset($byName[$key]) && count($byName[$key]) == 1) {
				$ids[] = $byName[$key][0];
			} elseif (isset($byName[$key])) {
				$report['warnings'][] = array('row' => $line, 'text' => 'Категорій «' . $item . '» кілька — вкажіть шлях, наприклад «Фарбування > Окисники». Пропущено.');
			} else {
				$report['warnings'][] = array('row' => $line, 'text' => 'Категорію «' . $item . '» не знайдено — пропущено (нові категорії створюються в адмінці).');
			}
		}

		// вказано одну категорію — товар видно і в її верхніх розділах
		if (count($cells) == 1 && $ids) {
			foreach ($this->db->query("SELECT path_id FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$ids[0] . "' AND path_id <> '" . (int)$ids[0] . "' ORDER BY level DESC")->rows as $row) {
				$ids[] = (int)$row['path_id'];
			}
		}

		return array_values(array_unique($ids));
	}

	private function path($category_id) {
		if ($this->paths === null) {
			$this->paths = array();
			$query = $this->db->query("SELECT cp.category_id, GROUP_CONCAT(cd.name ORDER BY cp.level SEPARATOR ' > ') AS path FROM `" . DB_PREFIX . "category_path` cp JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = cp.path_id AND cd.language_id = '" . $this->lang . "') GROUP BY cp.category_id");

			foreach ($query->rows as $row) {
				$this->paths[(int)$row['category_id']] = $this->plain($row['path']);
			}
		}

		return isset($this->paths[$category_id]) ? $this->paths[$category_id] : '';
	}

	private function headerKey($title) {
		$norm = function ($text) {
			return preg_replace('/[^\p{L}\p{N}]+/u', '', utf8_strtolower((string)$text));
		};
		$key = $norm($title);

		// заголовки з вивантаження + інші поширені написи
		foreach (self::$columns as $column => $info) {
			if ($norm($info[0]) === $key) {
				return $column;
			}
		}

		return isset(self::$aliases[$key]) ? self::$aliases[$key] : null;
	}

	private function column($sql) {
		$out = array();

		foreach ($this->db->query($sql)->rows as $row) {
			$values = array_values($row);
			$out[$values[0]] = $values[1];
		}

		return $out;
	}

	private function rrpTable() {
		static $exists = null;

		if ($exists === null) {
			$exists = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_product'")->num_rows;
		}

		return $exists;
	}

	/* Текст з бази (з HTML-сутностями) і з файлу — той самий: перенос рядка й пробіли по краях не важливі */
	private function same($saved, $text) {
		return trim(str_replace("\r", '', $this->plain($saved))) === trim(str_replace("\r", '', $text));
	}

	// у базі тексти OpenCart зберігаються з HTML-сутностями (як після форми адмінки)
	private function plain($value) {
		return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
	}

	private function enc($value) {
		return htmlspecialchars((string)$value, ENT_COMPAT, 'UTF-8');
	}

	private function number($value) {
		return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
	}
}

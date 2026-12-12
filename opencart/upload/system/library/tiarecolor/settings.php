<?php
/**
 * Tiarecolor — значення налаштувань теми за замовчуванням і приведення збережених налаштувань до поточного формату.
 * Спільне для адмінки (форма «Тема Tiarecolor») і вітрини (catalog/model/extension/tiarecolor/theme.php).
 */
class TiarecolorSettings {
	public static function defaults() {
		return array(
			'phones'        => array('+38 (067) 254 56 45', '+38 (050) 000 00 00', '+38 (093) 000 00 00'),
			'email'         => 'hello@tiarecolor.ua',
			'schedule'      => 'Пн–Пт 9:00–18:00',
			'topbar'        => 'Безкоштовна доставка Новою Поштою від 2000 ₴',
			'messengers'    => array(),
			'socials'       => array('instagram' => 'https://www.instagram.com/tiarecolor.ua/'),
			'hero'          => array(),
			'marquee'       => array('Фарбування', 'Pro hair', 'Професійна техніка', 'Волосся', 'Оригінальна косметика', 'Fanola', 'Стайлінг', 'Tiarecolor'),
			'tiles'         => array(),
			'promo'         => self::promoDefault(),
			'verify'        => self::verifyDefault(),
			'instagram_tag' => '@tiarecolor.ua',
			'instagram'     => array(),
			'home_seo_title' => '',
			'home_seo_text'  => '',
			'free_shipping' => 2000,
			'new_days'      => 60,
			'hits'          => array(),
			'ready'         => array(),
			'menu_promos'   => self::menuPromosDefault(),
			'brand_sizes'   => array(),
			'info'          => array('about' => 1, 'delivery' => 2, 'returns' => 3, 'faq' => 4, 'loyalty' => 5, 'masters' => 6, 'offer' => 7, 'privacy' => 8),
			'master_group_id' => 2,
			'referral_commission' => 10,
			// beauty coins клієнтам: % від покупок (без акційних товарів) за рівнем — сума виконаних замовлень від N грн
			'coins_status'  => 1,
			'coins_levels'  => array(array(5000, 1), array(10000, 2), array(20000, 3), array(30000, 4), array(40000, 5))
		);
	}

	public static function menuPromosDefault() {
		return array(
			array('image' => 'catalog/tiarecolor/menu/banner-hair-type-bg.webp', 'label' => 'Готові рішення', 'title' => 'Підбір за типом волосся', 'accent' => '', 'button' => 'Обрати', 'href' => ''),
			array('image' => 'catalog/tiarecolor/menu/banner-sale-bg.webp', 'label' => 'Акції тижня', 'title' => 'Знижки до', 'accent' => '40%', 'button' => '', 'href' => '')
		);
	}

	public static function promoDefault() {
		return array('image' => 'catalog/tiarecolor/promo/summer-sale-bg.webp', 'href' => '', 'alt' => '', 'badge' => 'Супер пропозиція літній розпродаж Fanola');
	}

	public static function verifyDefault() {
		return array(
			'image'  => 'catalog/tiarecolor/banners/verification.webp',
			'title'  => 'Спеціальні умови після верифікації',
			'text'   => 'Завантажте документ, підтвердіть статус — і отримайте доступ до спеціальних умов, реферальної програми та кешбеку з покупок ваших клієнтів.',
			'button' => 'Пройти верифікацію',
			'href'   => ''
		);
	}

	// фото з «запеченим» текстом із вёрстки → фони без тексту (текст тепер HTML)
	private static $baked = array(
		'catalog/tiarecolor/menu/banner-hair-type.webp' => 'catalog/tiarecolor/menu/banner-hair-type-bg.webp',
		'catalog/tiarecolor/menu/banner-sale.webp'      => 'catalog/tiarecolor/menu/banner-sale-bg.webp',
		'catalog/tiarecolor/promo/summer-sale.webp'     => 'catalog/tiarecolor/promo/summer-sale-bg.webp'
	);

	private static function isPath($value) {
		return is_string($value) && preg_match('#/[^/]+\.(svg|png|webp|jpe?g|gif)$#i', $value);
	}

	/** Збережені налаштування (будь-якої попередньої версії) → поточний формат. */
	public static function upgrade($saved) {
		$s = array_replace(self::defaults(), is_array($saved) ? $saved : array());

		// слайди: «рукописне слово» було картинкою (script = шлях, script_alt = слово) — тепер текст
		foreach ($s['hero'] as &$slide) {
			$slide = (array)$slide;

			if (!isset($slide['script']) || self::isPath($slide['script'])) {
				$slide['script'] = isset($slide['script_alt']) ? $slide['script_alt'] : '';
			}

			unset($slide['script_alt']);
		}

		unset($slide);

		// банери меню: були картинки з текстом {image, href, alt}
		$menu = array();
		$defaults = self::menuPromosDefault();

		foreach (array_slice(array_values((array)$s['menu_promos']), 0, 2) as $i => $item) {
			$item = (array)$item;

			if (!array_key_exists('title', $item)) {
				$image = isset($item['image']) ? $item['image'] : '';
				$item = array_replace($defaults[$i], array('href' => isset($item['href']) ? $item['href'] : ''), ($image && !isset(self::$baked[$image])) ? array('image' => $image) : array());
			}

			if (!empty($item['image']) && isset(self::$baked[$item['image']])) {
				$item['image'] = self::$baked[$item['image']];
			}

			$menu[] = array_replace(array('image' => '', 'label' => '', 'title' => '', 'accent' => '', 'button' => '', 'href' => ''), $item);
		}

		$s['menu_promos'] = $menu;

		// банер акцій: додалась надпис-«печатка»
		$promo = array_replace(array('image' => '', 'href' => '', 'alt' => ''), (array)$s['promo']);

		if (!array_key_exists('badge', $promo)) {
			$baked = isset(self::$baked[$promo['image']]) || $promo['image'] === '';
			$promo['badge'] = $baked ? self::promoDefault()['badge'] : '';
		}

		if (isset(self::$baked[$promo['image']])) {
			$promo['image'] = self::$baked[$promo['image']];
		}

		$s['promo'] = $promo;

		// блок «Верифікація»: було лише фото (verify_image)
		if (isset($s['verify_image'])) {
			if (empty($saved['verify'])) {
				$s['verify']['image'] = $s['verify_image'];
			}

			unset($s['verify_image']);
		}

		$s['verify'] = array_replace(self::verifyDefault(), (array)$s['verify']);

		return $s;
	}

	/** Текст з поля textarea → HTML: перенос рядка = <br>. Старі значення з <br> лишаються як є. */
	public static function lines($text) {
		$text = html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');

		return preg_replace('/\r?\n/', "<br>\n", trim($text));
	}

	/** Для textarea в адмінці: <br> → перенос рядка. */
	public static function unlines($text) {
		return preg_replace('#\s*(<|&lt;)br\s*/?(>|&gt;)\s*#i', "\n", (string)$text);
	}
}

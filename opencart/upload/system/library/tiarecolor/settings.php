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
			'ready'         => self::readyDefault(),
			'ready_groups'  => self::readyGroupsDefault(),
			'ready_promos'  => self::readyPromosDefault(),
			'menu_promos'   => self::menuPromosDefault(),
			'masters_category' => 0,
			'masters_promos' => self::mastersPromosDefault(),
			'learn_href'    => '',
			'brand_sizes'   => array(),
			'info'          => array('about' => 1, 'delivery' => 2, 'returns' => 3, 'faq' => 4, 'loyalty' => 5, 'masters' => 6, 'offer' => 7, 'privacy' => 8),
			'master_group_id' => 2,
			'referral_commission' => 10,
			'master_min_order' => 3000,   // ціни майстра діють від цієї суми товарів у кошику (за цінами майстра); 0 — завжди
			// накопичувальна знижка: рівень за сумою оплачених замовлень покупця (окремо роздріб і майстри), діє автоматично в кошику
			'discount_status'   => 1,
			'discount_retail'   => array(array(5000, 1), array(10000, 2), array(20000, 3), array(30000, 4), array(40000, 5)),
			'discount_master'   => array(array(30000, 1), array(40000, 2), array(50000, 3), array(60000, 4), array(70000, 5)),
			'discount_statuses' => self::paidStatusesDefault(),
			'discount_skip_special' => 0,
			// beauty coins: бали % від покупок (без акційних товарів) за рівнем — вимкнено, поки немає умов від клієнта
			'coins_status'  => 0,
			'coins_levels'  => array(array(5000, 1), array(10000, 2), array(20000, 3), array(30000, 4), array(40000, 5))
		);
	}

	// «оплачені» замовлення: В обробці, Відправлено, Виконано, Оброблено (стандартні статуси OpenCart / ocStore)
	public static function paidStatusesDefault() {
		return array(2, 3, 5, 15);
	}

	/**
	 * Рівень накопичувальної знижки за сумою оплачених замовлень.
	 * $levels — [[від суми, %], …]; повертає level (0 — ще немає), percent, next_from, next_percent, left (скільки ще купити), count.
	 */
	/**
	 * Правило цін майстра для кошика (system/library/cart/cart.php через tiarecolor.ocmod.xml): [група майстрів, мінімальна сума].
	 * $raw — збережені налаштування теми (config module_tiarecolor_settings). Мінімум 0 — правило не діє.
	 */
	public static function masterRule($raw) {
		$s = self::upgrade(is_array($raw) ? $raw : array());

		return array((int)$s['master_group_id'], (float)$s['master_min_order']);
	}

	/** Рівні знижки [[від суми, %], …] — лише коректні, за зростанням суми */
	public static function levelRows($levels) {
		$rows = array();

		foreach ((array)$levels as $row) {
			$row = array_values((array)$row);

			if (isset($row[0], $row[1]) && (float)$row[0] >= 0 && (float)$row[1] > 0) {
				$rows[] = array((float)$row[0], (float)$row[1]);
			}
		}

		usort($rows, function ($a, $b) {
			return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0);
		});

		return $rows;
	}

	public static function level($levels, $sum) {
		$rows = self::levelRows($levels);

		$out = array('level' => 0, 'percent' => 0, 'next_from' => 0, 'next_percent' => 0, 'left' => 0, 'count' => count($rows), 'sum' => (float)$sum);

		foreach ($rows as $i => $row) {
			if ((float)$sum + 0.005 >= $row[0]) {
				$out['level'] = $i + 1;
				$out['percent'] = $row[1];
			} elseif (!$out['next_from']) {
				$out['next_from'] = $row[0];
				$out['next_percent'] = $row[1];
				$out['left'] = $row[0] - (float)$sum;
			}
		}

		return $out;
	}

	public static function menuPromosDefault() {
		return array(
			array('image' => 'catalog/tiarecolor/menu/banner-hair-type-bg.webp', 'label' => 'Готові рішення', 'title' => 'Підбір за типом волосся', 'accent' => '', 'button' => 'Обрати', 'href' => ''),
			array('image' => 'catalog/tiarecolor/menu/banner-sale-bg.webp', 'label' => 'Акції тижня', 'title' => 'Знижки до', 'accent' => '40%', 'button' => '', 'href' => '')
		);
	}

	/* «Готові рішення» (меню з макета 14.12): пункт = група (колонка меню) + назва + тег товарів або посилання */
	public static function readyDefault() {
		$rows = array(
			array('За типом волосся', 'Для сухого волосся', 'сухе волосся'),
			array('За типом волосся', 'Для пошкодженого волосся', 'пошкоджене волосся'),
			array('За типом волосся', 'Для фарбованого волосся', 'фарбоване волосся'),
			array('За типом волосся', 'Для блонду', 'освітлене волосся'),
			array('За типом волосся', 'Для кучерявого волосся', 'кучеряве волосся'),
			array('За типом волосся', 'Після кератину', 'після кератину'),
			array('За типом волосся', 'Для тонкого волосся', 'тонке волосся'),
			array('За типом волосся', "Для об'єму", "об'єм"),
			array('За станом шкіри голови', 'Для жирної шкіри голови', 'жирна шкіра голови'),
			array('За станом шкіри голови', 'Проти лупи', 'проти лупи'),
			array('За станом шкіри голови', 'Проти випадіння', 'проти випадіння'),
			array('За станом шкіри голови', 'Для чутливої шкіри голови', 'чутлива шкіра голови'),
			array('Спеціальний догляд', 'Хелатне миття та глибоке очищення', 'глибоке очищення'),
			array('Спеціальний догляд', 'Антижовтий догляд', 'антижовтий'),
			array('Спеціальний догляд', 'Підтримка холодних шоколадних відтінків', 'холодні відтінки'),
			array('Спеціальний догляд', 'Захист кольору', 'захист кольору'),
			array('Спеціальний догляд', 'Відновлення після освітлення', 'відновлення')
		);
		$out = array();

		foreach ($rows as $row) {
			$out[] = array('group' => $row[0], 'name' => $row[1], 'tag' => $row[2], 'href' => '');
		}

		return $out;
	}

	/** Групи «Готових рішень»: картинка (без неї — іконка теми) і необов'язкове посилання заголовка */
	public static function readyGroupsDefault() {
		return array(
			array('name' => 'За типом волосся', 'image' => '', 'href' => ''),
			array('name' => 'За станом шкіри голови', 'image' => '', 'href' => ''),
			array('name' => 'Спеціальний догляд', 'image' => '', 'href' => '')
		);
	}

	/* Список «Готових рішень» з install.sql до 15.12 — його замінюємо новим із групами; змінений клієнтом лишається */
	private static $readyOld = array('Для фарбованого волосся', 'Для освітленого волосся', 'Для сухого й пошкодженого', 'Блиск і сяйво', 'Проти мідних відтінків', 'Хіти продажу');

	/* Картки праворуч у меню «Готові рішення» і «Для майстрів»: без фону — однотонні (беж / рожева) */
	public static function readyPromosDefault() {
		return array(
			array('image' => '', 'label' => 'Бестселери', 'title' => 'Хіти продажу цього місяця', 'accent' => '', 'button' => 'Дивитись', 'href' => ''),
			array('image' => '', 'label' => 'Подарункові сертифікати', 'title' => 'Подарунок для майстра', 'accent' => '', 'button' => 'Обрати', 'href' => '')
		);
	}

	public static function mastersPromosDefault() {
		return array(
			array('image' => '', 'label' => "Великі об'єми", 'title' => 'Шампуні та кондиціонери', 'accent' => '5–10 л', 'button' => '', 'href' => ''),
			array('image' => '', 'label' => 'Навчання', 'title' => 'Курси та гайди для майстрів', 'accent' => '', 'button' => 'Детальніше', 'href' => '')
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

		foreach (array('ready_promos', 'masters_promos') as $key) {
			$cards = array();

			foreach (array_slice(array_values((array)$s[$key]), 0, 2) as $item) {
				$cards[] = array_replace(array('image' => '', 'label' => '', 'title' => '', 'accent' => '', 'button' => '', 'href' => ''), (array)$item);
			}

			$s[$key] = $cards;
		}

		// «Готові рішення»: 15.12 пункти отримали групи (колонки меню). Стандартний список з install.sql → новий з макета, свій — лишається (без групи)
		$ready = array_values((array)$s['ready']);
		$grouped = false;
		$names = array();

		foreach ($ready as $item) {
			$item = (array)$item;
			$grouped = $grouped || array_key_exists('group', $item);
			$names[] = isset($item['name']) ? (string)$item['name'] : '';
		}

		if ($ready && !$grouped && $names === self::$readyOld) {
			$ready = self::readyDefault();
		}

		$s['ready'] = array();

		foreach ($ready as $item) {
			$s['ready'][] = array_replace(array('group' => '', 'name' => '', 'tag' => '', 'href' => ''), (array)$item);
		}

		$groups = array();

		foreach ((array)$s['ready_groups'] as $group) {
			$groups[] = array_replace(array('name' => '', 'image' => '', 'href' => ''), (array)$group);
		}

		$s['ready_groups'] = $groups;
		$s['masters_category'] = (int)$s['masters_category'];
		$s['master_min_order'] = max(0, (int)$s['master_min_order']);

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

		// 12.12: за ТЗ клієнта рівні — це знижка, а не beauty coins. Сайтам, де знижки ще не налаштовували, нарахування балів вимикається
		if (is_array($saved) && $saved && !array_key_exists('discount_status', $saved)) {
			$s['coins_status'] = 0;
		}

		foreach (array('discount_retail', 'discount_master', 'coins_levels') as $key) {
			$rows = array();

			foreach ((array)$s[$key] as $row) {
				$row = array_values((array)$row);

				if (isset($row[0], $row[1]) && $row[0] !== '' && $row[1] !== '' && (float)$row[1] > 0) {
					$rows[] = array((float)$row[0], (float)$row[1]);
				}
			}

			usort($rows, function ($a, $b) {
				return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0);
			});

			$s[$key] = $rows;
		}

		$s['discount_statuses'] = array_values(array_unique(array_map('intval', (array)$s['discount_statuses'])));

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

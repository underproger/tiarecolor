<?php
/**
 * Tiarecolor — поля теми у формі товару (викликається подіями модуля extension/module/tiarecolor):
 *   вкладка «Загальне» — «Короткий опис», «Спосіб застосування», «Склад INCI», «Інструкція»: на сайті це вкладки товару.
 *     Зберігаються як атрибути групи «Вкладки товару» — на вкладці «Атрибути» вони більше не показуються, щоб не плутатись;
 *   вкладка «Дані» — «Рекомендована ціна продажу» (для майстрів) і «Група об'ємів»;
 *   після збереження характеристики товару стають значеннями фільтрів каталогу (OCFilter).
 */
class ControllerExtensionTiarecolorProduct extends Controller {
	// поле → початок назви атрибута (за ним же атрибут шукає вітрина), назва для нового атрибута, підпис, висота, підказка
	private $tabs = array(
		'lead'        => array('короткий опис', 'Короткий опис (під назвою товару)', 'Короткий опис', 2, 'Одне-два речення під назвою товару.'),
		'usage'       => array('спосіб застосування', 'Спосіб застосування', 'Спосіб застосування', 5, 'Кожен крок — з нового рядка, номери додаються самі. Рядок, що починається з «Увага:», стає попередженням. Порожньо — на сайт береться з іншого об\'єму цього товару, а якщо й там немає — підказка й кнопка «Запитати менеджера».'),
		'ingredients' => array('склад', 'Склад INCI', 'Склад INCI', 5, 'Порожньо — на сайт береться з іншого об\'єму цього товару, а якщо й там немає — підказка й кнопка «Запитати менеджера».'),
		'manual'      => array('інструкція', 'Інструкція (посилання на PDF)', 'Інструкція (PDF)', 1, 'Посилання на файл, наприклад /image/catalog/tiarecolor/docs/instruction.pdf. Порожньо — кнопки немає.')
	);

	/* id атрибутів «Вкладки товару»; $create — створити, яких немає */
	private function attributes($create = false) {
		$ids = array();
		$language_id = (int)$this->config->get('config_language_id');

		foreach ($this->db->query("SELECT ad.attribute_id, ad.name FROM " . DB_PREFIX . "attribute_description ad JOIN " . DB_PREFIX . "attribute a ON (a.attribute_id = ad.attribute_id) ORDER BY a.sort_order, ad.attribute_id")->rows as $row) {
			$name = utf8_strtolower(html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'));

			foreach ($this->tabs as $key => $tab) {
				if (!isset($ids[$key]) && utf8_strpos($name, $tab[0]) === 0) {
					$ids[$key] = (int)$row['attribute_id'];
				}
			}
		}

		if ($create && count($ids) < count($this->tabs)) {
			$group = $this->db->query("SELECT attribute_group_id FROM " . DB_PREFIX . "attribute_group_description WHERE name = 'Вкладки товару' LIMIT 1")->row;

			if ($group) {
				$group_id = (int)$group['attribute_group_id'];
			} else {
				$this->db->query("INSERT INTO " . DB_PREFIX . "attribute_group SET sort_order = '99'");
				$group_id = (int)$this->db->getLastId();

				foreach ($this->languages() as $language) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "attribute_group_description SET attribute_group_id = '" . $group_id . "', language_id = '" . (int)$language['language_id'] . "', name = 'Вкладки товару'");
				}
			}

			foreach ($this->tabs as $key => $tab) {
				if (!isset($ids[$key])) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "attribute SET attribute_group_id = '" . $group_id . "', sort_order = '99'");
					$ids[$key] = (int)$this->db->getLastId();

					foreach ($this->languages() as $language) {
						$this->db->query("INSERT INTO " . DB_PREFIX . "attribute_description SET attribute_id = '" . $ids[$key] . "', language_id = '" . (int)$language['language_id'] . "', name = '" . $this->db->escape($tab[1]) . "'");
					}
				}
			}
		}

		return $ids;
	}

	private function languages() {
		return $this->db->query("SELECT language_id FROM " . DB_PREFIX . "language")->rows;
	}

	private function table() {
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->productTable();
	}

	/* view/catalog/product_form/before — атрибути вкладок редагуються полями, тож у таблиці «Атрибути» їх немає */
	public function before(&$route, &$data) {
		if (empty($data['product_attributes']) || !is_array($data['product_attributes'])) {
			return;
		}

		$ids = array_flip($this->attributes());
		$rows = array();

		foreach ($data['product_attributes'] as $row) {
			if (!isset($ids[(int)$row['attribute_id']])) {
				$rows[] = $row;
			}
		}

		$data['product_attributes'] = $rows;
	}

	/* view/catalog/product_form/after — додає поля у форму */
	public function form(&$route, &$args, &$output) {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

		$output = $this->tabFields($output, $product_id);
		$output = $this->dataFields($output, $product_id);
		$output = $this->filterHints($output);
	}

	/* підказки: характеристики самі стають фільтрами каталогу (вкладку OCFilter модуль додає скриптом) */
	private function filterHints($output) {
		$hint = function ($text) {
			return '<div class="alert alert-info"><i class="fa fa-info-circle"></i> ' . $text . '</div>';
		};
		$output = preg_replace('#(<div[^>]*id="tab-attribute"[^>]*>)#', '$1' . $hint('Характеристики видно в картці товару, і після збереження вони одразу стають фільтрами каталогу. Кілька значень пишіть через кому: «Сухе, Тонке».'), $output, 1);
		$script = 'var tcTries = 0, tcTimer = setInterval(function() { var $tab = $("#tab-ocfilter"); if ($tab.children().length) { clearInterval(tcTimer); $tab.prepend(' . json_encode($hint('Ця вкладка заповнюється сама з вкладки «Характеристики», коли ви зберігаєте товар. Позначайте тут лише ті фільтри, яких немає серед характеристик.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '); } else if (++tcTries > 60) { clearInterval(tcTimer); } }, 250);';

		return strpos($output, '</body>') !== false ? str_replace('</body>', '<script>' . $script . '</script></body>', $output) : $output . '<script>' . $script . '</script>';
	}

	private function tabFields($output, $product_id) {
		$ids = $this->attributes();
		$post = isset($this->request->post['tc_tabs']) ? (array)$this->request->post['tc_tabs'] : null;
		$saved = array();

		if ($product_id && $ids) {
			foreach ($this->db->query("SELECT attribute_id, language_id, text FROM " . DB_PREFIX . "product_attribute WHERE product_id = '" . $product_id . "' AND attribute_id IN (" . implode(',', $ids) . ")")->rows as $row) {
				$saved[(int)$row['language_id']][array_search((int)$row['attribute_id'], $ids)] = $row['text'];
			}
		}

		return preg_replace_callback('#(name="product_description\[(\d+)\]\[description\]".*?</textarea>\s*</div>\s*</div>)#s', function ($m) use ($saved, $post) {
			$l = (int)$m[2];
			$html = '';

			foreach ($this->tabs as $key => $tab) {
				// значення в базі вже з HTML-сутностями, як усі поля форм OpenCart
				$value = $post !== null ? (isset($post[$l][$key]) ? (string)$post[$l][$key] : '') : (isset($saved[$l][$key]) ? $saved[$l][$key] : '');
				$value = str_replace(array('<', '>'), array('&lt;', '&gt;'), $value);
				$id = 'input-tc-' . $key . $l;
				$control = $tab[3] > 1
					? '<textarea name="tc_tabs[' . $l . '][' . $key . ']" rows="' . $tab[3] . '" id="' . $id . '" class="form-control">' . $value . '</textarea>'
					: '<input type="text" name="tc_tabs[' . $l . '][' . $key . ']" value="' . $value . '" id="' . $id . '" class="form-control" />';
				$html .= '<div class="form-group"><label class="col-sm-2 control-label" for="' . $id . '">' . $tab[2] . '</label><div class="col-sm-10">' . $control . '<p class="help-block">' . $tab[4] . '</p></div></div>';
			}

			return $m[1] . $html;
		}, $output);
	}

	private function dataFields($output, $product_id) {
		$rrp = '';
		$variant = '';

		if ($product_id) {
			$this->table();
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . $product_id . "'")->row;

			if ($row) {
				$rrp = (float)$row['rrp'] > 0 ? rtrim(rtrim($row['rrp'], '0'), '.') : '';
				$variant = $row['variant'];
			}
		}

		if (isset($this->request->post['tc_rrp'])) {
			$rrp = (string)$this->request->post['tc_rrp'];
			$variant = isset($this->request->post['tc_variant']) ? (string)$this->request->post['tc_variant'] : '';
		}

		$e = function ($value) {
			return htmlspecialchars(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		};
		$group = function ($id, $label, $name, $value, $placeholder, $help) use ($e) {
			return '<div class="form-group"><label class="col-sm-2 control-label" for="' . $id . '">' . $label . '</label><div class="col-sm-10"><input type="text" name="' . $name . '" value="' . $e($value) . '" placeholder="' . $placeholder . '" id="' . $id . '" class="form-control"/><p class="help-block">' . $help . '</p></div></div>';
		};

		// після «Ціна»
		$output = $this->insert($output, 'id="input-price"', $group('input-tc-rrp', 'Рекомендована ціна продажу', 'tc_rrp', $rrp, 'порожньо — роздрібна ціна', 'Тема Tiarecolor: бачать лише майстри в картці товару — «Рекомендована ціна продажу». Порожньо — показується звичайна (роздрібна) ціна товару.'));
		// після «Модель»
		$output = $this->insert($output, 'id="input-model"', $group('input-tc-variant', "Група об'ємів", 'tc_variant', $variant, 'наприклад, argan-shampoo', "Щоб на сторінці товару можна було вибрати інший об'єм. Зазвичай заповнювати не треба: товари одного бренду з однаковою назвою й різним об'ємом («Шампунь …, 350 мл» і «Шампунь …, 1000 мл») поєднуються самі. Якщо назви різні — впишіть цим товарам однаковий код."));

		return $output;
	}

	/* група полів одразу після тієї, де стоїть $anchor */
	private function insert($output, $anchor, $field) {
		$at = strpos($output, $anchor);

		if ($at === false) {
			return $output;
		}

		// кінець групи: </div> колонки (між ними може бути текст помилки у власному div) і </div> групи
		$next = strpos($output, '<div class="form-group', $at);
		$pos = strrpos(substr($output, 0, $next === false ? strlen($output) : $next), '</div>');

		return $next === false || $pos === false ? $output : substr($output, 0, $pos + 6) . $field . substr($output, $pos + 6);
	}

	/* model/catalog/product/{add,edit,delete}Product/after */
	public function save(&$route, &$args, &$output) {
		$this->table();

		if (strpos($route, 'deleteProduct') !== false) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . (int)$args[0] . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . (int)$args[0] . "'");

			return;
		}

		if (!isset($this->request->post['tc_rrp'])) {
			return;   // збереження не з форми товару (наприклад, імпорт з Excel пише сам)
		}

		$product_id = strpos($route, 'addProduct') !== false ? (int)$output : (int)$args[0];

		if (!$product_id) {
			return;
		}

		$rrp = max(0, (float)str_replace(array(',', ' ', "\xc2\xa0"), array('.', '', ''), (string)$this->request->post['tc_rrp']));
		$variant = isset($this->request->post['tc_variant']) ? utf8_substr(trim((string)$this->request->post['tc_variant']), 0, 64) : '';

		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_product` SET product_id = '" . $product_id . "', rrp = '" . $rrp . "', variant = '" . $this->db->escape($variant) . "' ON DUPLICATE KEY UPDATE rrp = '" . $rrp . "', variant = '" . $this->db->escape($variant) . "'");

		if (isset($this->request->post['tc_tabs']) && is_array($this->request->post['tc_tabs'])) {
			$this->saveTabs($product_id, $this->request->post['tc_tabs']);
		}

		// характеристики товару → фільтри каталогу (OCFilter), як після завантаження з Excel
		require_once DIR_SYSTEM . 'library/tiarecolor/units.php';
		$units = new TiarecolorUnits($this->registry);
		$units->filters(array($product_id));

		$this->model_extension_module_tiarecolor->clearLists();
	}

	/* $tabs: array(language_id => array(lead|usage|ingredients|manual => текст з HTML-сутностями)); ключ, якого немає, не змінюється */
	public function saveTabs($product_id, $tabs) {
		$ids = $this->attributes(true);

		foreach ($tabs as $language_id => $values) {
			foreach ($this->tabs as $key => $tab) {
				if (!is_array($values) || !array_key_exists($key, $values)) {
					continue;
				}

				$text = trim((string)$values[$key]);

				$this->db->query("DELETE FROM " . DB_PREFIX . "product_attribute WHERE product_id = '" . (int)$product_id . "' AND attribute_id = '" . (int)$ids[$key] . "' AND language_id = '" . (int)$language_id . "'");

				if ($text !== '') {
					$this->db->query("INSERT INTO " . DB_PREFIX . "product_attribute SET product_id = '" . (int)$product_id . "', attribute_id = '" . (int)$ids[$key] . "', language_id = '" . (int)$language_id . "', text = '" . $this->db->escape($text) . "'");
				}
			}
		}
	}

	/* Поточні тексти вкладок одного товару (для Excel): array(lead => …, usage => …) */
	public function getTabs($product_id = 0) {
		$ids = $this->attributes();
		$out = array();

		if ($ids) {
			foreach ($this->db->query("SELECT product_id, attribute_id, text FROM " . DB_PREFIX . "product_attribute WHERE language_id = '" . (int)$this->config->get('config_language_id') . "'" . ($product_id ? " AND product_id = '" . (int)$product_id . "'" : '') . " AND attribute_id IN (" . implode(',', $ids) . ")")->rows as $row) {
				$out[(int)$row['product_id']][array_search((int)$row['attribute_id'], $ids)] = $row['text'];
			}
		}

		return $product_id ? (isset($out[$product_id]) ? $out[$product_id] : array()) : $out;
	}
}

<?php
/**
 * Tiarecolor — оновлення даних без phpMyAdmin. Файли updates/NN.php приходять разом з кодом (архівом або через
 * Розширення → «Установник розширень»), а виконує їх кнопка «Оновити дані» в Дизайн → «Тема Tiarecolor».
 * Виконані номери — oc_setting, code tiarecolor_updates. Перед змінами таблиці копіюються в oc_tcold_NN_*:
 * якщо якась команда не пройде, дані повертаються самі. Зберігається копія лише останнього оновлення.
 *
 * Файл оновлення повертає title, sql (команди — ті самі, що в sql/update-NN.sql) або run (функція, яка отримує registry) і
 * tables — через пробіл назви таблиць без префікса, які ця функція змінює.
 */
class TiarecolorUpdates {
	private $db;
	private $dir;
	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->dir = DIR_SYSTEM . 'library/tiarecolor/updates/';
	}

	/** Оновлення, яких на цьому сайті ще не виконували: номер => назва */
	public function pending() {
		$done = array();
		$list = array();

		foreach ($this->db->query("SELECT `key` FROM " . DB_PREFIX . "setting WHERE store_id = '0' AND code = 'tiarecolor_updates'")->rows as $row) {
			$done[(int)substr($row['key'], strlen('tiarecolor_updates_'))] = true;
		}

		foreach ((array)glob($this->dir . '*.php') as $file) {
			$number = (int)basename($file, '.php');

			if ($number && !isset($done[$number])) {
				$update = include($file);
				$list[$number] = $update['title'];
			}
		}

		ksort($list);

		return $list;
	}

	/** Виконує одне оновлення й повертає кількість команд; якщо щось не пройшло — виняток, а дані вже повернуто */
	public function run($number) {
		$number = (int)$number;

		if (!is_file($this->dir . $number . '.php')) {
			throw new Exception('Немає файлу оновлення №' . $number);
		}

		$update = include($this->dir . $number . '.php');
		$commands = isset($update['sql']) ? $this->commands($update['sql']) : array();
		$tables = $this->tables($commands);

		foreach (isset($update['tables']) ? explode(' ', $update['tables']) : array() as $table) {
			if ($this->db->query("SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . $table)) . "'")->num_rows) {
				$tables[] = DB_PREFIX . $table;
			}
		}

		$tables = array_unique($tables);

		$this->copy($number, $tables);

		try {
			foreach ($commands as $sql) {
				$this->db->query($sql);
			}

			if (isset($update['run'])) {
				call_user_func($update['run'], $this->registry);
			}
		} catch (Throwable $e) {
			$this->restore($number, $tables);

			throw new Exception($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
		}

		// копії попередніх оновлень більше не потрібні
		foreach ($this->db->query("SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX)) . "tcold\\_%'")->rows as $row) {
			if (strpos(current($row), DB_PREFIX . 'tcold_' . $number . '_') !== 0) {
				$this->db->query("DROP TABLE `" . current($row) . "`");
			}
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "setting WHERE store_id = '0' AND code = 'tiarecolor_updates' AND `key` = 'tiarecolor_updates_" . $number . "'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "setting SET store_id = '0', code = 'tiarecolor_updates', `key` = 'tiarecolor_updates_" . $number . "', `value` = '" . date('Y-m-d H:i:s') . "', serialized = '0'");

		return count($commands);
	}

	/** «Установник розширень» пам'ятає свої файли, і його «Видалити» стерло б частину теми — записи про наші архіви прибираємо */
	public function forgetInstalls() {
		foreach ($this->db->query("SELECT extension_install_id FROM " . DB_PREFIX . "extension_install WHERE filename LIKE 'tiarecolor-update-%'")->rows as $row) {
			$this->db->query("DELETE FROM " . DB_PREFIX . "extension_path WHERE extension_install_id = '" . (int)$row['extension_install_id'] . "'");
			$this->db->query("DELETE FROM " . DB_PREFIX . "extension_install WHERE extension_install_id = '" . (int)$row['extension_install_id'] . "'");
		}
	}

	/** Файл SQL → окремі команди: команда закінчується рядком із «;» у кінці, рядки з «--» — пояснення */
	private function commands($text) {
		$commands = array();
		$sql = '';

		foreach (preg_split('/\r?\n/', $text) as $line) {
			if ($sql === '' && (trim($line) === '' || strpos($line, '--') === 0)) {
				continue;
			}

			$sql .= ($sql === '' ? '' : "\n") . $line;

			if (substr(rtrim($line), -1) == ';') {
				$commands[] = $this->prefix(rtrim(rtrim($sql), ';'));
				$sql = '';
			}
		}

		if (trim($sql) !== '') {
			$commands[] = $this->prefix($sql);
		}

		return $commands;
	}

	private function prefix($sql) {
		return DB_PREFIX == 'oc_' ? $sql : preg_replace('/\boc_(?=[a-z])/', DB_PREFIX, $sql);
	}

	/** Які таблиці змінює оновлення (без кешу фільтрів — він збирається сам) */
	private function tables($commands) {
		$tables = array();

		foreach ($commands as $sql) {
			if (preg_match('/^(?:UPDATE|INSERT|REPLACE|DELETE)(?:\s+IGNORE)?(?:\s+INTO|\s+FROM)?\s+`?([a-z0-9_]+)/i', $sql, $match) && strpos($match[1], 'cache') === false) {
				$tables[$match[1]] = true;
			}
		}

		return array_keys($tables);
	}

	private function copyName($number, $table) {
		return DB_PREFIX . 'tcold_' . $number . '_' . substr($table, strlen(DB_PREFIX));
	}

	private function copy($number, $tables) {
		foreach ($tables as $table) {
			$this->db->query("DROP TABLE IF EXISTS `" . $this->copyName($number, $table) . "`");
			$this->db->query("CREATE TABLE `" . $this->copyName($number, $table) . "` LIKE `" . $table . "`");
			$this->db->query("INSERT INTO `" . $this->copyName($number, $table) . "` SELECT * FROM `" . $table . "`");
		}
	}

	private function restore($number, $tables) {
		foreach ($tables as $table) {
			$this->db->query("DELETE FROM `" . $table . "`");
			$this->db->query("INSERT INTO `" . $table . "` SELECT * FROM `" . $this->copyName($number, $table) . "`");
		}
	}
}

<?php
/**
 * Tiarecolor — службові команди з консолі хостингу (без входу в адмінку):
 *   php tc-cli.php <папка сайту> import <файл.xlsx> [--dry] [--qty=100] [--fresh]
 *   php tc-cli.php <папка сайту> photos <папка з фото або файл.zip>
 *   php tc-cli.php <папка сайту> prices <курс> <націнка роздріб %> [<націнка майстер %>] [<округлення>]
 *   php tc-cli.php <папка сайту> sql <файл.sql> — виконати SQL-оновлення (префікс oc_ замінюється на префікс сайту)
 *   php tc-cli.php <папка сайту> update         — нові оновлення даних (те саме, що кнопка «Оновити дані» в налаштуваннях теми)
 *   php tc-cli.php <папка сайту> refresh        — модифікатори (OCMOD) і кеш
 *   php tc-cli.php <папка сайту> cache          — лише кеш
 */
if (PHP_SAPI !== 'cli') {
	exit;
}

list(, $root, $command) = $argv + array('', '', '');
$args = array_values(array_filter(array_slice($argv, 3), function ($a) { return strpos($a, '--') !== 0; }));
$flags = array();

foreach (array_slice($argv, 3) as $a) {
	if (strpos($a, '--') === 0) {
		list($k, $v) = explode('=', substr($a, 2), 2) + array('', '1');
		$flags[$k] = $v;
	}
}

$args = array_map(function ($a) { return file_exists($a) ? realpath($a) : $a; }, $args);
$root = rtrim(realpath($root), '/');
ini_set('memory_limit', '512M');
set_time_limit(0);
$_SERVER = array_merge($_SERVER, array('HTTP_HOST' => 'localhost', 'SERVER_PORT' => 443, 'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'REQUEST_METHOD' => 'GET', 'SCRIPT_NAME' => '/admin/index.php', 'PHP_SELF' => '/admin/index.php', 'SERVER_NAME' => 'localhost', 'REQUEST_URI' => '/admin/', 'DOCUMENT_ROOT' => $root, 'HTTP_USER_AGENT' => 'cli', 'HTTP_ACCEPT_LANGUAGE' => 'uk'));
chdir($root . '/admin');
define('VERSION', '3.0.4.1');
require($root . '/admin/config.php');
require(DIR_SYSTEM . 'startup.php');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT & ~E_NOTICE);
ini_set('display_errors', '1');

$registry = new Registry();
$config = new Config();
$config->load('default');
$config->load('admin');
$registry->set('config', $config);
$registry->set('log', new Log($config->get('error_filename') ?: 'error.log'));
$registry->set('event', new Event($registry));
$registry->set('load', new Loader($registry));
$registry->set('request', new Request());
$registry->set('response', new class { public $data = array(); public function __call($n, $a) { if ($n === 'redirect') { throw new Exception('redirect'); } } });
$db = new DB($config->get('db_engine') ?: DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, defined('DB_PORT') ? DB_PORT : 3306);
$registry->set('db', $db);

foreach ($db->query("SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id = '0'")->rows as $row) {
	$config->set($row['key'], $row['serialized'] ? json_decode($row['value'], true) : $row['value']);
}

$row = $db->query("SELECT language_id, code FROM `" . DB_PREFIX . "language` WHERE code = '" . $db->escape($config->get('config_admin_language')) . "'")->row;
$config->set('config_language_id', $row ? (int)$row['language_id'] : 1);
$registry->set('cache', new Cache($config->get('cache_engine') ?: 'file', $config->get('cache_expire') ?: 3600));
$registry->set('session', new class { public $data = array('user_token' => 'cli'); });
$registry->set('user', new class { public function hasPermission() { return true; } public function getId() { return 0; } });
$registry->set('url', new class { public function link($r, $a = '') { return $r . '&' . $a; } });
$registry->set('document', new Document());
$language = new Language($row ? $row['code'] : 'uk-ua');
$registry->set('language', $language);

$clean = function () use ($db) {
	$n = 0;

	foreach (glob(DIR_CACHE . '*') as $path) {
		if (is_file($path) && basename($path) !== 'index.html') {
			$n += @unlink($path) ? 1 : 0;
		} elseif (is_dir($path)) {
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

			foreach ($it as $file) {
				$file->isDir() ? @rmdir($file->getPathname()) : ($n += @unlink($file->getPathname()) ? 1 : 0);
			}
		}
	}

	if ($db->query("SHOW TABLES LIKE '" . DB_PREFIX . "ocfilter_cache'")->num_rows) {
		$db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_cache`");
	}

	echo 'кеш: видалено файлів ' . $n . "\n";
};

$load = $registry->get('load');

if ($command === 'import') {
	require_once(DIR_SYSTEM . 'library/tiarecolor/xlsx.php');
	$load->model('extension/module/tiarecolor_excel');
	$started = microtime(true);
	$rows = TiarecolorXlsx::read($args[0]);
	$report = $registry->get('model_extension_module_tiarecolor_excel')->import($rows, isset($flags['dry']), array('quantity' => isset($flags['qty']) ? (int)$flags['qty'] : 100, 'fresh' => isset($flags['fresh'])));
	echo basename($args[0]), ': рядків ', $report['rows'], ', товарів ', $report['products'], ', відтінків ', $report['shades'], ' | створено ', $report['created'], ', оновлено ', $report['updated'], ', без змін ', $report['unchanged'], ', пропущено ', $report['skipped'], ' | ', round(microtime(true) - $started, 1), " с\n";

	if (isset($flags['v'])) {
		echo '  колонки: ', implode(' · ', $report['columns']), "\n  не використано: ", implode(', ', $report['unknown']), "\n";
	}

	foreach (array('errors' => 'ПОМИЛКА', 'warnings' => 'увага') as $k => $label) {
		foreach ($report[$k] as $item) {
			echo '  ', $label, $item['row'] ? ' рядок ' . $item['row'] : '', ': ', $item['text'], "\n";
		}
	}
} elseif ($command === 'photos') {
	$load->model('extension/module/tiarecolor_excel');
	$units = $registry->get('model_extension_module_tiarecolor_excel')->units();
	$ok = 0;
	$list = array();

	if (is_dir($args[0])) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($args[0], FilesystemIterator::SKIP_DOTS)) as $file) {
			$list[] = $file->getPathname();
		}
	}

	foreach ($list as $path) {
		$result = $units->attach($path, file_get_contents($path));
		$ok += $result[0] ? 1 : 0;
		echo $result[0] ? '  + ' : '  ? ', basename($path), ' — ', $result[1], "\n";
	}

	echo 'фото: ', $ok, ' з ', count($list), "\n";
} elseif ($command === 'prices') {
	require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');
	$load->model('extension/module/tiarecolor_excel');
	$model = $registry->get('model_extension_module_tiarecolor_excel');
	$model->units()->savePrices(array('rate' => $args[0], 'retail' => $args[1], 'master' => isset($args[2]) ? $args[2] : null, 'round' => isset($args[3]) ? $args[3] : 1));
	echo json_encode($model->reprice(isset($flags['force']))), "\n";
} elseif ($command === 'sql') {
	$text = preg_replace('/^--.*$/m', '', str_replace('`oc_', '`' . DB_PREFIX, preg_replace('/\boc_(?=[a-z])/', DB_PREFIX, file_get_contents($args[0]))));
	$done = 0;

	// запити розділяє «;» поза лапками
	foreach (preg_split('/;(?=(?:[^\'\\\\]|\\\\.|\'(?:[^\'\\\\]|\\\\.)*\')*$)/s', $text) ?: array() as $query) {
		if (trim($query) !== '') {
			$db->query(trim($query));
			echo '  ', mb_substr(preg_replace('/\s+/', ' ', trim($query)), 0, 110), ' — змінено рядків: ', $db->countAffected(), "\n";
			$done++;
		}
	}

	echo basename($args[0]), ': запитів ', $done, "\n";
} elseif ($command === 'update') {
	require_once(DIR_SYSTEM . 'library/tiarecolor/updates.php');
	$load->model('extension/module/tiarecolor');
	$registry->get('model_extension_module_tiarecolor')->productTable();
	$updates = new TiarecolorUpdates($registry);

	foreach ($updates->pending() as $number => $title) {
		$started = microtime(true);
		$updates->run($number);
		echo $title, ' — ', round(microtime(true) - $started, 1), " с\n";
	}

	$clean();
} elseif ($command === 'refresh') {
	require_once(DIR_APPLICATION . 'controller/marketplace/modification.php');
	// список модифікаторів, який адмінка показує після оновлення, у консолі не потрібен
	$controller = new class($registry) extends ControllerMarketplaceModification { protected function getList() {} };

	try {
		$controller->refresh();
	} catch (Exception $e) {
		if ($e->getMessage() !== 'redirect') {
			throw $e;
		}
	}

	$files = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DIR_MODIFICATION, FilesystemIterator::SKIP_DOTS)) as $file) {
		$files += $file->getExtension() === 'php' || $file->getExtension() === 'twig' ? 1 : 0;
	}

	echo 'модифікатори: файлів ' . $files . "\n";
	$clean();
} elseif ($command === 'cache') {
	$clean();
} else {
	echo "невідома команда\n";
}

<?php
/**
 * Tiarecolor — Каталог → «Товари в Excel»: ціни із закупівлі в EUR (курс, націнки, перерахунок) і фото товарів архівом.
 * Викликається з extension/module/tiarecolor (excelprices, excelrate, excelphotos), щоб діяли його права доступу.
 */
require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');

class ControllerExtensionTiarecolorGoods extends Controller {
	const MAX = 1073741824;   // архів фото — до 1 ГБ
	const STEP = 8;           // секунд на один запит розпаковування

	private function can() {
		return $this->user->hasPermission('modify', 'extension/module/tiarecolor');
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function model() {
		$this->load->model('extension/module/tiarecolor_excel');

		return $this->model_extension_module_tiarecolor_excel;
	}

	/** Дані для сторінки «Товари в Excel» */
	public function data() {
		$units = $this->model()->units();
		$prices = $units->prices();
		$show = function ($value) {
			return $value === null ? '' : rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
		};

		return array(
			'rate'   => $show($prices['rate']),
			'retail' => $show($prices['retail']),
			'master' => $show($prices['master']),
			'round'  => $prices['round'],
			'ready'  => $units->ready(),
			'totals' => $units->totals()
		);
	}

	/* ---------- Курс і націнки: зберегти й перерахувати ---------- */
	public function prices() {
		$post = $this->request->post;
		$values = array();
		$names = array('rate' => 'Курс', 'retail' => 'Націнка для роздрібу', 'master' => 'Націнка для майстрів');

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$this->can()) {
			$this->json(array('error' => 'Немає прав на зміну.'));

			return;
		}

		foreach ($names as $key => $name) {
			$raw = isset($post[$key]) ? str_replace(array(' ', "\xc2\xa0", '%', ','), array('', '', '', '.'), trim((string)$post[$key])) : '';

			if ($raw !== '' && (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 10000)) {
				$this->json(array('error' => '«' . $name . '»: впишіть число.'));

				return;
			}

			$values[$key] = $raw === '' ? null : (float)$raw;
		}

		if ($values['rate'] !== null && $values['rate'] <= 0) {
			$this->json(array('error' => 'Курс має бути більший за нуль.'));

			return;
		}

		if ($values['master'] !== null && $values['retail'] !== null && $values['master'] > $values['retail']) {
			$this->json(array('error' => 'Націнка для майстрів більша за роздрібну — ціна майстра вийшла б вищою.'));

			return;
		}

		$values['round'] = isset($post['round']) && in_array((int)$post['round'], array(1, 5, 10), true) ? (int)$post['round'] : 1;

		@set_time_limit(300);
		$units = $this->model()->units();
		$units->savePrices($values);

		if (!$units->ready()) {
			$this->json(array('success' => 'Збережено. Щоб порахувати ціни, потрібні курс і націнка для роздрібу.', 'data' => $this->data()));

			return;
		}

		$report = $this->model()->reprice(!empty($post['force']));
		$text = 'Збережено. Ціни змінено: ' . $report['changed'] . ', без змін: ' . $report['same'] . '.';

		if ($report['manual']) {
			$text .= ' Не чіпали ' . $report['manual'] . ' — у них ціну змінювали вручну (щоб перерахувати й ці, поставте галочку).';
		}

		$this->json(array('success' => $text, 'data' => $this->data()));
	}

	/* ---------- Офіційний курс НБУ ---------- */
	public function rate() {
		if (!$this->can()) {
			$this->json(array('error' => 'Немає прав на зміну.'));

			return;
		}

		$curl = curl_init('https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange?valcode=EUR&json');
		curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (Tiarecolor)'));
		$json = json_decode((string)curl_exec($curl), true);
		curl_close($curl);

		if (!isset($json[0]['rate']) || !is_numeric($json[0]['rate'])) {
			$this->json(array('error' => 'НБУ зараз не відповідає — впишіть курс вручну.'));

			return;
		}

		$this->json(array('rate' => round((float)$json[0]['rate'], 4), 'date' => isset($json[0]['exchangedate']) ? (string)$json[0]['exchangedate'] : ''));
	}

	/* ---------- Фото: файли або ZIP. Вантажаться частинами, архів розбирається кількома запитами ---------- */
	public function photos() {
		$post = $this->request->post;
		$id = isset($post['id']) ? preg_replace('/[^a-z0-9]/', '', (string)$post['id']) : '';
		$name = isset($post['name']) ? html_entity_decode((string)$post['name'], ENT_QUOTES, 'UTF-8') : '';

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$this->can() || strlen($id) < 10) {
			$this->json(array('error' => 'Некоректний запит або немає прав на зміну.'));

			return;
		}

		@set_time_limit(180);
		$temp = DIR_UPLOAD . 'tcphoto-' . (int)$this->user->getId() . '-' . $id . '.part';

		if (isset($post['from'])) {
			$this->unzip($temp, max(0, (int)$post['from']));

			return;
		}

		$part = isset($this->request->files['part']) ? $this->request->files['part'] : null;
		$index = isset($post['index']) ? (int)$post['index'] : 0;
		$total = isset($post['total']) ? (int)$post['total'] : 0;

		if (!$part || $total < 1 || $index < 0 || $index >= $total) {
			$this->json(array('error' => 'Некоректний запит.'));

			return;
		}

		if ($part['error'] != UPLOAD_ERR_OK || !is_uploaded_file($part['tmp_name'])) {
			$this->json(array('error' => 'Частина файлу не завантажилась (код ' . (int)$part['error'] . '). Спробуйте ще раз.'));

			return;
		}

		if ($index == 0) {
			// недовантажені файли, старші за добу
			foreach ((array)glob(DIR_UPLOAD . 'tcphoto-*.part') as $old) {
				if (is_file($old) && filemtime($old) < time() - 86400) {
					@unlink($old);
				}
			}

			@unlink($temp);
		} elseif (!is_file($temp)) {
			$this->json(array('error' => 'Завантаження перервалось. Почніть спочатку.'));

			return;
		}

		$in = fopen($part['tmp_name'], 'rb');
		$out = fopen($temp, 'ab');

		if (!$in || !$out) {
			$this->json(array('error' => 'Не вдалося записати файл на сервер: перевірте місце на хостингу.'));

			return;
		}

		stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		clearstatcache();

		if (filesize($temp) > self::MAX) {
			@unlink($temp);
			$this->json(array('error' => 'Архів завеликий: до ' . (self::MAX / 1048576) . ' МБ. Розділіть фото на кілька архівів.'));

			return;
		}

		if ($index < $total - 1) {
			$this->json(array('next' => $index + 1));

			return;
		}

		// справжній вид файлу — за вмістом
		$head = (string)file_get_contents($temp, false, null, 0, 4);

		if (substr($head, 0, 2) === 'PK') {
			$this->unzip($temp, 0);

			return;
		}

		$result = $this->model()->units()->attach($name, (string)file_get_contents($temp));
		@unlink($temp);
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->clearLists();
		$this->json(array('done' => true, $result[0] ? 'ok' : 'bad' => array(array($name, $result[1]))));
	}

	/* Кілька файлів архіву за один запит; next — з якого продовжити */
	private function unzip($temp, $from) {
		$zip = new ZipArchive();

		if (!is_file($temp) || $zip->open($temp) !== true) {
			@unlink($temp);
			$this->json(array('error' => 'Архів пошкоджено або це не ZIP. Архіви RAR і 7z збережіть як ZIP.'));

			return;
		}

		$units = $this->model()->units();
		$out = array('ok' => array(), 'bad' => array(), 'total' => $zip->numFiles);
		$started = microtime(true);

		for ($i = $from; $i < $zip->numFiles; $i++) {
			if (microtime(true) - $started > self::STEP) {
				break;
			}

			$name = $this->entryName($zip, $i);
			$info = $zip->statIndex($i);

			// папки, службові файли Mac, не фото
			if ($name === '' || substr($name, -1) === '/' || preg_match('#(^|/)(__MACOSX|\.)#', $name) || !preg_match('/\.(jpe?g|jfif|png|webp|gif)$/i', $name)) {
				if ($name !== '' && substr($name, -1) !== '/' && !preg_match('#(^|/)(__MACOSX|\.|Thumbs\.db)#i', $name)) {
					$out['bad'][] = array($name, 'не фото JPG, PNG або WebP');
				}

				continue;
			}

			if ($info['size'] > 41943040) {
				$out['bad'][] = array($name, 'файл більший за 40 МБ');

				continue;
			}

			$result = $units->attach($name, (string)$zip->getFromIndex($i));
			$out[$result[0] ? 'ok' : 'bad'][] = array(preg_replace('#^.*/#u', '', $name), $result[1]);
		}

		$zip->close();

		if ($i < $out['total']) {
			$out['from'] = $i;
		} else {
			$out['done'] = true;
			@unlink($temp);
			$this->load->model('extension/module/tiarecolor');
			$this->model_extension_module_tiarecolor->clearLists();
		}

		$this->json($out);
	}

	/* Назва файлу в архіві: UTF-8, а в старих архівах Windows — CP866 */
	private function entryName($zip, $index) {
		$raw = $zip->getNameIndex($index, ZipArchive::FL_ENC_RAW);

		if ($raw === false) {
			return '';
		}

		return preg_match('//u', $raw) ? $raw : (string)@iconv('CP866', 'UTF-8//IGNORE', $raw);
	}
}

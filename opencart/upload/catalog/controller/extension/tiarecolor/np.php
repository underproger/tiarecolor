<?php
/**
 * Tiarecolor — підказки «Нової Пошти» для оформлення замовлення й адрес у кабінеті (JSON).
 *   index.php?route=extension/tiarecolor/np/city&q=            — населені пункти
 *   index.php?route=extension/tiarecolor/np/point&settlement=&city=&kind=&q= — відділення (branch), поштомати (locker) або все (any)
 *   index.php?route=extension/tiarecolor/np/street&settlement=&q= — вулиці
 *   index.php?route=extension/tiarecolor/np/price&city=&kind=   — орієнтовна вартість доставки цього кошика
 * exact=1 (місто й відділення) — не список, а одне: те, що покупець дописав сам, якщо воно однозначне.
 * Відповідь — {"rows": [...], "note": "пояснення під списком"}; рядок з "off" обрати не можна (посилка для нього заважка).
 * {"off": true} — довідник недоступний: поля стають звичайними, покупець вписує адресу сам.
 */
class ControllerExtensionTiarecolorNp extends Controller {
	// забагато запитів з однієї адреси — поводимося так, ніби довідник недоступний
	private function allowed() {
		$this->load->model('extension/tiarecolor/guard');

		if ($this->model_extension_tiarecolor_guard->allow('np')) {
			return true;
		}

		$this->rows(null);

		return false;
	}

	private function np() {
		$this->load->model('extension/shipping/tiarecolor_np');

		return $this->model_extension_shipping_tiarecolor_np->api();
	}

	private function get($key) {
		return isset($this->request->get[$key]) ? html_entity_decode((string)$this->request->get[$key], ENT_QUOTES, 'UTF-8') : '';
	}

	public function city() {
		if (!$this->allowed()) {
			return;
		}

		if ($this->get('exact')) {
			$row = $this->np()->city($this->get('q'), $this->get('ref'));
			$rows = $row ? array($row) : ($row === null ? null : array());
		} else {
			$rows = $this->np()->cities($this->get('q'));
		}

		$this->rows($rows === null ? null : array_map(function ($row) {
			return array('ref' => $row['ref'], 'settlement' => $row['settlement'], 'value' => $row['label'], 'title' => $row['text'], 'note' => $row['points'] ? '' : ($row['courier'] ? 'лише кур’єр' : 'немає доставки'), 'points' => $row['points'], 'streets' => $row['streets']);
		}, $rows));
	}

	public function point() {
		if (!$this->allowed()) {
			return;
		}

		$kind = in_array($this->get('kind'), array('branch', 'locker', 'any')) ? $this->get('kind') : 'branch';

		$city = array('settlement' => $this->get('settlement'), 'ref' => $this->get('city'));

		if ($this->get('exact') && $kind != 'any') {
			$row = $this->np()->point($city, $kind, $this->get('q'));
			$rows = $row ? array($row) : ($row === null ? null : array());
		} else {
			$rows = $this->np()->points($city, $kind, $this->get('q'));
		}

		if ($rows === null) {
			$this->rows(null);

			return;
		}

		$out = array();
		$near = '';
		$blocked = 0;

		foreach ($rows as $row) {
			$limit = $kind == 'any' ? '' : $this->model_extension_shipping_tiarecolor_np->limit($row);
			$near = $row['near'] ? trim(strtok($row['title'], ',')) : $near;
			$blocked += $limit !== '';
			$out[] = array('ref' => $row['ref'], 'value' => $row['title'], 'title' => $row['title'], 'note' => $limit !== '' ? $limit : $row['note'], 'off' => $limit !== '');
		}

		// усі відповіді однакові (поштомати не приймуть таку вагу) — одне пояснення замість сорока рядків
		if ($blocked && $blocked == count($out) && $kind == 'locker') {
			$this->rows(array(), $out[0]['note']);

			return;
		}

		$this->rows($out, $near !== '' ? 'Тут немає ' . ($kind == 'locker' ? 'поштоматів' : 'відділень') . '. Найближче місто: ' . $near . '.' : '');
	}

	public function street() {
		if (!$this->allowed()) {
			return;
		}

		$rows = $this->np()->streets($this->get('settlement'), $this->get('q'));

		$this->rows($rows === null ? null : array_map(function ($row) {
			return array('ref' => $row['ref'], 'value' => $row['title'], 'title' => $row['title'], 'note' => '', 'off' => false);
		}, $rows));
	}

	public function price() {
		if (!$this->allowed()) {
			return;
		}

		$this->load->model('extension/shipping/tiarecolor_np');

		$kind = in_array($this->get('kind'), array('branch', 'locker', 'courier')) ? $this->get('kind') : 'branch';

		$this->json(array('text' => $this->model_extension_shipping_tiarecolor_np->priceText($this->get('city'), $kind)));
	}

	private function rows($rows, $note = '') {
		$this->json($rows === null ? array('off' => true) : array('rows' => $rows, 'note' => $note));
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));

		// довідник «Нової Пошти» відповідає до кількох секунд: за цей час покупець міг поставити галочку бонусів або вже підтвердити замовлення
		require_once(DIR_SYSTEM . 'library/tiarecolor/session.php');
		TiarecolorSession::fresh($this->session);
	}
}

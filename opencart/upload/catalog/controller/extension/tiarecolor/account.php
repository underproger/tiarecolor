<?php
/**
 * Tiarecolor — сторінки кабінету, яких немає в OpenCart:
 *   extension/tiarecolor/account/verify     — верифікація майстра: форма з документами / стан заявки
 *   extension/tiarecolor/account/referrals  — реферальне посилання й покупки рефералів (партнерська програма OpenCart)
 *   extension/tiarecolor/account/send       — POST: заявка на верифікацію (лист адміністратору з документами)
 */
class ControllerExtensionTiarecolorAccount extends Controller {
	public function __construct($registry) {
		parent::__construct($registry);
		// попередження PHP (наприклад, коли поштовий сервер не відповідає) — лише в журнал: у відповіді на форму вони зламали б JSON
		$this->config->set('config_error_display', 0);
	}


	private function guard($route) {
		if (!$this->customer->isLogged()) {
			$this->session->data['redirect'] = $this->url->link($route, '', true);
			$this->response->redirect($this->url->link('account/login', '', true));

			return false;
		}

		return true;
	}

	private function render($template, $title, $data) {
		$this->document->setTitle($title);

		if (method_exists($this->document, 'setRobots')) {
			$this->document->setRobots('noindex,nofollow');
		}

		$data['heading_title'] = $title;
		$data['breadcrumbs'] = array(
			array('text' => 'Головна', 'href' => $this->url->link('common/home')),
			array('text' => 'Кабінет', 'href' => $this->url->link('account/account', '', true)),
			array('text' => $title, 'href' => '')
		);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view($template, $data));
	}

	/* ---------- Верифікація майстра ---------- */
	public function verify() {
		if (!$this->guard('extension/tiarecolor/account/verify')) {
			return;
		}

		$this->load->model('extension/tiarecolor/account');
		$this->load->model('extension/tiarecolor/theme');

		$m = $this->model_extension_tiarecolor_account;
		$info = $m->info();
		$request = $m->verification();

		if ($m->isMaster()) {
			$state = 'ok';
		} elseif (!empty($request['status']) && $request['status'] == 'rejected') {
			$state = 'rejected';
		} elseif ($request) {
			$state = 'wait';
		} else {
			$state = 'form';
		}

		$theme_info = $this->model_extension_tiarecolor_theme->get('info');

		$data['state'] = $state;
		$data['request'] = $request;
		// щойно зареєструвався з роллю «Майстер / салон»
		$data['welcome'] = !empty($this->session->data['tc_master_welcome']) && $state == 'form';
		unset($this->session->data['tc_master_welcome']);
		$data['reason'] = $state == 'rejected' && !empty($request['reason']) ? $request['reason'] : '';
		// після відмови форма заповнена даними попередньої заявки
		$data['customer'] = array(
			'name' => $state == 'rejected' && !empty($request['name']) ? $request['name'] : trim($info['firstname'] . ' ' . $info['lastname']),
			'telephone' => $state == 'rejected' && !empty($request['phone']) ? $request['phone'] : $info['telephone'],
			'email' => $info['email'],
			'salon' => $state == 'rejected' && !empty($request['salon']) ? $request['salon'] : '',
			'address' => $state == 'rejected' && !empty($request['address']) ? $request['address'] : ''
		);
		$data['action'] = $this->url->link('extension/tiarecolor/account/send', '', true);
		$data['privacy'] = isset($theme_info['privacy']) ? $this->url->link('information/information', 'information_id=' . (int)$theme_info['privacy']) : '';

		$this->render('extension/tiarecolor/verify', $state == 'form' || $state == 'rejected' ? 'Верифікація майстра' : 'Статус і верифікація', $data);
	}

	/* POST: заявка з документами → лист адміністратору (файли вкладенням) + позначка «на перевірці» в профілі */
	public function send() {
		$json = array();

		if (!$this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('account/login', '', true);
		} elseif ($this->request->server['REQUEST_METHOD'] != 'POST') {
			$json['error'] = 'Некоректний запит.';
		}

		$p = function ($key) {
			return isset($this->request->post[$key]) ? trim((string)$this->request->post[$key]) : '';
		};

		// довше, ніж дозволяє поле, — обрізаємо по знаках, а не посередині коду на зразок &quot;
		$cut = function ($value, $length) {
			return htmlspecialchars(utf8_substr(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), 0, $length), ENT_COMPAT, 'UTF-8');
		};

		// заявку вже надіслано або підтверджено (форма лишилась у сусідній вкладці, двічі натиснуто «Надіслати») — показуємо її стан
		if (!$json) {
			$this->load->model('extension/tiarecolor/account');

			$sent = $this->model_extension_tiarecolor_account->verification();

			if ($this->model_extension_tiarecolor_account->isMaster() || ($sent && (empty($sent['status']) || $sent['status'] != 'rejected'))) {
				$json['redirect'] = $this->url->link('extension/tiarecolor/account/verify', '', true);
			}
		}

		if (!$json) {
			$this->load->model('extension/tiarecolor/theme');

			$name = trim(preg_replace('/\s+/u', ' ', $p('name')));
			$phone = $this->model_extension_tiarecolor_theme->phone($p('phone'));

			if (!preg_match('/\p{L}.* .*\p{L}/u', html_entity_decode($name, ENT_QUOTES, 'UTF-8'))) {
				$json['error']['name'] = 'Вкажіть ім’я та прізвище.';
			} elseif (utf8_strlen(html_entity_decode($name, ENT_QUOTES, 'UTF-8')) > 65) {
				$json['error']['name'] = 'Ім’я та прізвище — до 65 символів.';
			}

			if ($phone === '') {
				$json['error']['phone'] = $p('phone') === '' ? 'Вкажіть телефон.' : 'Перевірте номер: потрібно 10 цифр, наприклад 067 123 45 67.';
			}

			if (empty($this->request->post['agree'])) {
				$json['error']['agree'] = 'Потрібна згода на обробку даних.';
			}
		}

		// документи: JPG / PNG / PDF, до 10 МБ, до 5 файлів
		$files = array();

		if (!$json) {
			$uploads = isset($this->request->files['documents']) ? $this->request->files['documents'] : array();
			$names = isset($uploads['name']) ? (array)$uploads['name'] : array();

			foreach ($names as $i => $name) {
				if ($uploads['error'][$i] == UPLOAD_ERR_NO_FILE) {
					continue;
				}

				$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

				if ($uploads['error'][$i] != UPLOAD_ERR_OK || !is_uploaded_file($uploads['tmp_name'][$i])) {
					$json['error']['documents'] = 'Не вдалося завантажити файл «' . htmlspecialchars($name) . '».';
				} elseif (!in_array($ext, array('jpg', 'jpeg', 'png', 'pdf'))) {
					$json['error']['documents'] = 'Формат файлу «' . htmlspecialchars($name) . '» не підтримується: JPG, PNG або PDF.';
				} elseif ($uploads['size'][$i] > 10 * 1024 * 1024) {
					$json['error']['documents'] = 'Файл «' . htmlspecialchars($name) . '» більший за 10 МБ.';
				} else {
					$mime = function_exists('mime_content_type') ? mime_content_type($uploads['tmp_name'][$i]) : '';

					if ($mime && !in_array($mime, array('image/jpeg', 'image/png', 'application/pdf'))) {
						$json['error']['documents'] = 'Файл «' . htmlspecialchars($name) . '» не схожий на зображення чи PDF.';
					} else {
						// імена файлів на диску — до 255 байтів, а українська літера займає два; лапки й дужки в назві ні до чого
						$title = preg_replace('/[\x00-\x1F\x7F<>"\/\\\\:*?|]+/u', ' ', html_entity_decode(pathinfo(basename($name), PATHINFO_FILENAME), ENT_QUOTES, 'UTF-8'));
						$files[] = array('name' => (trim(utf8_substr((string)$title, 0, 60)) ?: 'документ') . '.' . $ext, 'tmp' => $uploads['tmp_name'][$i]);
					}
				}
			}

			if (!$files && empty($json['error']['documents'])) {
				$json['error']['documents'] = 'Додайте документ: диплом, сертифікат або інше підтвердження.';
			}

			if (count($files) > 5) {
				$json['error']['documents'] = 'Не більше 5 файлів.';
			}
		}

		if (!$json) {
			$this->load->model('extension/tiarecolor/guard');

			if (!$this->model_extension_tiarecolor_guard->allow('verify')) {
				$json['error'] = 'Забагато спроб. Спробуйте трохи пізніше.';
			}
		}

		if (!$json) {
			$this->load->model('tool/upload');

			$saved = array();

			foreach ($files as $file) {
				$filename = $file['name'] . '.' . token(32);

				if (move_uploaded_file($file['tmp'], DIR_UPLOAD . $filename)) {
					$saved[] = array('name' => $file['name'], 'code' => $this->model_tool_upload->addUpload($file['name'], $filename), 'path' => DIR_UPLOAD . $filename);
				} else {
					$json['error'] = 'Не вдалося зберегти документ. Спробуйте ще раз або зверніться до менеджера.';
				}
			}

			// заявка без документа нікому не потрібна: те, що встигло зберегтися, прибираємо
			if ($json) {
				foreach ($saved as $file) {
					@unlink($file['path']);
				}
			}
		}

		if (!$json) {
			$request = array(
				'status' => 'wait',
				'date'   => date('Y-m-d H:i'),
				'name'   => $name,
				'phone'  => $phone,
				'salon'  => $cut($p('salon'), 64),
				'address'=> $cut($p('address'), 128),
				'files'  => array_map(function ($f) { return array('name' => $f['name'], 'code' => $f['code']); }, $saved)
			);

			$this->model_extension_tiarecolor_account->saveVerification($request);

			// лист адміністратору: дані заявки + документи вкладенням (оформлення сайту — system/library/tiarecolor/mail.php)
			require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

			$this->load->model('extension/tiarecolor/theme');

			$m = TiarecolorMail::styles();
			$e = function ($value) {
				return htmlspecialchars(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
			};
			$email = $this->customer->getEmail();
			$tel = preg_replace('/[^\d+]/', '', html_entity_decode($request['phone'], ENT_QUOTES, 'UTF-8'));
			$base = $this->config->get('config_secure') ? HTTPS_SERVER : HTTP_SERVER;

			$body  = '<p style="' . $m['label'] . '">Заявка майстра · ' . date('d.m.Y H:i') . '</p>';
			$body .= '<h1 class="tc-h1" style="' . $m['h1'] . '">Верифікація майстра</h1>';
			$body .= '<p style="' . $m['p'] . '">Покупець надіслав заявку на статус майстра' . ($saved ? ' — документи у вкладенні (' . count($saved) . ')' : '') . '.</p>';
			$body .= TiarecolorMail::rows(array(
				'Покупець'       => '<b>' . $e($request['name']) . '</b><br><span style="' . $m['muted'] . '">ID ' . (int)$this->customer->getId() . '</span>',
				'E-mail'         => '<a href="mailto:' . $e($email) . '" style="' . $m['link'] . '">' . $e($email) . '</a>',
				'Телефон'        => '<a href="tel:' . $tel . '" style="' . $m['link'] . '">' . $e($request['phone']) . '</a>',
				'Салон / студія' => $e($request['salon']),
				'Адреса'         => $e($request['address'])
			));
			$body .= '<p style="' . $m['small'] . '">Підтвердити або відхилити: адмінка → Покупці → «Заявки майстрів».</p>';
			$body .= '<p style="margin:26px 0 6px;text-align:center;"><a class="tc-btn" href="' . $e($base . 'admin/') . '" style="' . $m['btn'] . '">Відкрити адмінку</a></p>';

			// вкладення з людськими назвами (у сховищі файли мають випадковий суфікс)
			$copies = array();

			foreach ($saved as $file) {
				$copy = DIR_UPLOAD . 'tc-' . token(8) . '-' . preg_replace('/[^\w.\-]+/u', '_', $file['name']);

				if (@copy($file['path'], $copy)) {
					$copies[] = $copy;
				}
			}

			try {
				TiarecolorMail::send($this->config, $this->config->get('config_email'), 'Верифікація майстра: ' . html_entity_decode($request['name'], ENT_QUOTES, 'UTF-8'), TiarecolorMail::layout($this->model_extension_tiarecolor_theme->mailBrand(), 'Верифікація майстра', $body), $email, $copies);
			} catch (\Exception $e) {
				$this->log->write('Tiarecolor verify: ' . $e->getMessage());
			}

			foreach ($copies as $copy) {
				@unlink($copy);
			}

			$json['redirect'] = $this->url->link('extension/tiarecolor/account/verify', '', true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/* ---------- Реферали ---------- */
	public function referrals() {
		if (!$this->guard('extension/tiarecolor/account/referrals')) {
			return;
		}

		$this->load->model('extension/tiarecolor/account');
		$this->load->model('extension/tiarecolor/theme');

		$m = $this->model_extension_tiarecolor_account;

		// програма лише для майстрів (налаштування теми) — решту ведемо на заявку
		if (!$this->model_extension_tiarecolor_theme->hasReferral()) {
			$this->response->redirect($this->url->link('extension/tiarecolor/account/verify', '', true));

			return;
		}

		$affiliate = $m->affiliate(true);
		$stats = $m->referralStats();
		$money = function ($v) {
			return $this->model_extension_tiarecolor_theme->bonusText($v) . "\xc2\xa0грн";
		};

		$data['link'] = $m->referralLink($affiliate['tracking']);
		$data['commission'] = rtrim(rtrim(number_format((float)$affiliate['commission'], 2, '.', ''), '0'), '.');
		$data['stats'] = array('buyers' => $stats['buyers'], 'orders' => $stats['orders'], 'commission' => $money($stats['commission']));
		$data['rows'] = array();

		$page = isset($this->request->get['page']) ? max(1, min((int)$this->request->get['page'], (int)ceil($stats['orders'] / 20))) : 1;

		foreach ($m->referralOrders(($page - 1) * 20, 20) as $order) {
			$credited = round((float)$order['credited'], 2);
			$data['rows'][] = array(
				// ім'я вводить покупець: після скорочення прізвища — знову екрануємо (шаблони OpenCart виводять як є)
				'name'       => htmlspecialchars(html_entity_decode($order['firstname'], ENT_QUOTES, 'UTF-8') . ' ' . utf8_substr(html_entity_decode($order['lastname'], ENT_QUOTES, 'UTF-8'), 0, 1) . '.', ENT_QUOTES, 'UTF-8'),
				'date'       => date('d.m.y', strtotime($order['date_added'])),
				// від цієї суми й рахується кешбек: товари без знижок і промокодів покупця
				'total'      => $this->currency->format($order['goods'] === null ? $order['total'] : $order['goods'], $order['currency_code'], $order['currency_value']),
				// нараховано — лише після оплати; до неї показуємо, скільки буде, а за скасоване не буде нічого
				'credited'   => $credited > 0 ? $money($credited) : '',
				'wait'       => $credited <= 0 && (float)$order['commission'] > 0 && $m->statusKind($order['order_status_id']) != 'cancelled' ? $money($order['commission']) : ''
			);
		}

		$pagination = new Pagination();
		$pagination->total = $stats['orders'];
		$pagination->page = $page;
		$pagination->limit = 20;
		$pagination->url = $this->url->link('extension/tiarecolor/account/referrals', 'page={page}', true);
		$data['pager'] = $this->model_extension_tiarecolor_theme->pager($pagination->render());

		$data['for_all'] = $this->model_extension_tiarecolor_theme->get('referral_for') == 'all';

		$this->render('extension/tiarecolor/referrals', 'Реферальна програма', $data);
	}
}

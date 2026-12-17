<?php
/**
 * Tiarecolor — стандартні листи OpenCart (замовлення, реєстрація, відновлення пароля…) з захистом від збою пошти.
 * Якщо SMTP налаштовано неправильно, OpenCart кидає виняток просто під час оформлення: замовлення лишається
 * «без статусу», покупець бачить помилку. Тут лист надсилається тим самим контролером mail/*, але збій лише
 * записується в журнал помилок (Система → Обслуговування → Журнал помилок), а замовлення оформлюється.
 * Події mail_* в oc_event вказують сюди (див. SQL теми).
 */
class ControllerExtensionTiarecolorMailsafe extends Controller {
	private function run($action, &$route, &$args, &$output) {
		// попередження PHP від недоступного поштового сервера (fsockopen) лише в журнал: якщо «Показувати помилки» ввімкнено,
		// вони інакше потрапляють у відповідь реєстрації / оформлення і ламають її (вікно не закривається, замовлення «висить»)
		$display = $this->config->get('config_error_display');
		$this->config->set('config_error_display', 0);

		try {
			$handler = new Action($action);
			$handler->execute($this->registry, array(&$route, &$args, &$output));
		} catch (\Throwable $e) {
			$this->log->write('Tiarecolor: лист не надіслано (' . $action . '): ' . $e->getMessage() . ' — ' . $this->hint());
		} finally {
			$this->config->set('config_error_display', $display);
		}
	}

	// підказка до запису в журналі: найчастіша причина — адреса відправника не збігається з логіном SMTP
	private function hint() {
		if ($this->config->get('config_mail_engine') != 'smtp') {
			return 'перевірте Система → Налаштування → «Пошта».';
		}

		$from = trim((string)$this->config->get('config_email'));
		$login = trim((string)$this->config->get('config_mail_smtp_username'));
		$server = $this->config->get('config_mail_smtp_hostname') . ':' . $this->config->get('config_mail_smtp_port');

		if ($login === '' || $this->config->get('config_mail_smtp_password') == '') {
			return 'SMTP ' . $server . ' без логіна або пароля: більшість серверів не пересилає листи без авторизації. Заповніть Система → Налаштування → «Пошта».';
		}

		if (strtolower($from) !== strtolower($login)) {
			return 'відправник ' . $from . ' (Система → Налаштування → «Магазин» → E-Mail) не збігається з логіном SMTP ' . $login . ' — сервер ' . $server . ' такі листи не приймає. Вкажіть у «Магазин» → E-Mail ту саму скриньку, що й у логіні SMTP.';
		}

		return 'SMTP ' . $server . ', логін ' . $login . ': сервер відхилив адресу отримувача або відправника. Перевірте Система → Налаштування → «Пошта» і адресу покупця.';
	}

	public function order(&$route, &$args, &$output = null) {
		$this->run('mail/order', $route, $args, $output);
	}

	public function orderalert(&$route, &$args, &$output = null) {
		$this->run('mail/order/alert', $route, $args, $output);
	}

	public function register(&$route, &$args, &$output = null) {
		$this->run('mail/register', $route, $args, $output);
	}

	public function registeralert(&$route, &$args, &$output = null) {
		$this->run('mail/register/alert', $route, $args, $output);
	}

	public function forgotten(&$route, &$args, &$output = null) {
		$this->run('mail/forgotten', $route, $args, $output);
	}

	public function transaction(&$route, &$args, &$output = null) {
		$this->run('mail/transaction', $route, $args, $output);
	}

	public function affiliate(&$route, &$args, &$output = null) {
		$this->run('mail/affiliate', $route, $args, $output);
	}

	public function affiliatealert(&$route, &$args, &$output = null) {
		$this->run('mail/affiliate/alert', $route, $args, $output);
	}
}

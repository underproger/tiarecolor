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
		try {
			$handler = new Action($action);
			$handler->execute($this->registry, array(&$route, &$args, &$output));
		} catch (\Throwable $e) {
			$this->log->write('Tiarecolor: лист не надіслано (' . $action . '): ' . $e->getMessage() . ' — перевірте Система → Налаштування → «Пошта».');
		}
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

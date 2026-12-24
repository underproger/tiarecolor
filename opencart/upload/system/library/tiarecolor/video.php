<?php
/**
 * Tiarecolor — відео «Навчання» і «Відео-відгуки майстрів»: розбір посилань (YouTube, Vimeo, Instagram, TikTok, Facebook) і файлів mp4 / webm.
 * Спільне для адмінки (перевірка посилання, обкладинка) і вітрини (плеєр).
 */
class TiarecolorVideo {
	const DIR = 'catalog/tiarecolor/video/';

	public static $types = array(
		'learn'  => array('name' => 'Навчальні відео', 'route' => 'extension/tiarecolor/videos/learn', 'sub' => 'Техніки фарбування, догляд і робота з продуктами'),
		'review' => array('name' => 'Відео-відгуки майстрів', 'route' => 'extension/tiarecolor/videos/reviews', 'sub' => 'Майстри розповідають про косметику, з якою працюють щодня')
	);

	/** Посилання на відео → array(kind, id, embed, poster, tall) або null, якщо сервіс не підтримується. */
	public static function parse($link) {
		$link = trim(html_entity_decode((string)$link, ENT_QUOTES, 'UTF-8'));

		if ($link !== '' && !preg_match('#^https?://#i', $link)) {
			$link = 'https://' . ltrim($link, '/');
		}

		if (!filter_var($link, FILTER_VALIDATE_URL)) {
			return null;
		}

		$host = strtolower(preg_replace('/^(www|m|web)\./', '', (string)parse_url($link, PHP_URL_HOST)));

		if (in_array($host, array('youtube.com', 'youtu.be', 'youtube-nocookie.com', 'music.youtube.com'))) {
			if (preg_match('#(?:youtu\.be/|/shorts/|/embed/|/live/|/v/|[?&]v=)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#', $link, $m)) {
				$tall = strpos($link, '/shorts/') !== false;

				return array(
					'kind' => 'youtube', 'id' => $m[1], 'tall' => $tall, 'link' => $link,
					'embed' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&playsinline=1',
					'poster' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg'
				);
			}
		} elseif ($host == 'vimeo.com' || $host == 'player.vimeo.com') {
			if (preg_match('#vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d{6,12})(?:/([a-f0-9]{6,}))?#', $link, $m)) {
				return array('kind' => 'vimeo', 'id' => $m[1], 'tall' => false, 'link' => $link, 'embed' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1' . (!empty($m[2]) ? '&h=' . $m[2] : ''), 'poster' => '');
			}
		} elseif ($host == 'instagram.com') {
			if (preg_match('#instagram\.com/(?:[A-Za-z0-9_.]+/)?(reel|reels|p|tv)/([A-Za-z0-9_-]{5,})#', $link, $m)) {
				return array('kind' => 'instagram', 'id' => $m[2], 'tall' => true, 'link' => $link, 'embed' => 'https://www.instagram.com/' . ($m[1] == 'reels' ? 'reel' : $m[1]) . '/' . $m[2] . '/embed/', 'poster' => '');
			}
		} elseif ($host == 'tiktok.com') {
			if (preg_match('#/video/(\d{10,25})#', $link, $m)) {
				return array('kind' => 'tiktok', 'id' => $m[1], 'tall' => true, 'link' => $link, 'embed' => 'https://www.tiktok.com/player/v1/' . $m[1] . '?autoplay=1', 'poster' => '');
			}
		} elseif ($host == 'facebook.com' || $host == 'fb.watch') {
			return array('kind' => 'facebook', 'id' => '', 'tall' => false, 'link' => $link, 'embed' => 'https://www.facebook.com/plugins/video.php?autoplay=1&show_text=0&href=' . rawurlencode($link), 'poster' => '');
		}

		return null;
	}

	/** «1:05» із секунд */
	public static function time($seconds) {
		$seconds = (int)$seconds;

		if ($seconds <= 0) {
			return '';
		}

		$h = (int)floor($seconds / 3600);
		$m = (int)floor($seconds % 3600 / 60);

		return ($h ? $h . ':' . str_pad($m, 2, '0', STR_PAD_LEFT) : $m) . ':' . str_pad($seconds % 60, 2, '0', STR_PAD_LEFT);
	}
}

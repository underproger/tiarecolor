<?php
// розумний пошук: статистика запитів для сторінки «Пошук на сайті» в адмінці (без адрес, імен і акаунтів покупців)
return array(
	'title'  => '№25 від 30.12.2026: розумний пошук — статистика запитів',
	'tables' => 'tiarecolor_search',
	'run'    => function ($registry) {
		$registry->get('db')->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_search` (`search_id` int(11) NOT NULL AUTO_INCREMENT, `day` date NOT NULL, `query` varchar(80) NOT NULL, `fixed` varchar(80) NOT NULL DEFAULT '', `found` int(11) NOT NULL DEFAULT '0', `lost` tinyint(1) NOT NULL DEFAULT '0', `times` int(11) NOT NULL DEFAULT '0', `clicks` int(11) NOT NULL DEFAULT '0', `date_modified` datetime NOT NULL, PRIMARY KEY (`search_id`), UNIQUE KEY `day_query` (`day`, `query`)) ENGINE=MyISAM DEFAULT CHARSET=utf8");
	}
);

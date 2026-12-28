-- Оновлення 16 (28.12.2026): область не друкується в адресі замовлення.
-- Покупець вписує лише місто, тому «Київ» з налаштувань магазину потрапляв у кожну адресу («Одеса, Київ, Україна»).
UPDATE `oc_country` SET `address_format` = '{firstname} {lastname}\n{company}\n{address_1}\n{address_2}\n{city} {postcode}\n{country}' WHERE `iso_code_2` = 'UA' AND `address_format` = '';

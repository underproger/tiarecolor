-- Tiarecolor: налаштування OCFilter 4.8 під тему (виконати ПІСЛЯ встановлення модуля й «Копіювання фільтрів»).
-- Префікс таблиць: oc_.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- фільтри миттєві (без кнопки «Показати»), видимі й у батьківських категоріях
UPDATE oc_ocfilter_setting SET value = '0' WHERE `key` = 'search_button';
UPDATE oc_ocfilter_setting SET value = 'parent' WHERE `key` = 'category_visibility';
-- спецфільтри як у макеті: ціна (з урахуванням акцій), бренд, «Акція», «Новинка» (60 днів), «В наявності»
UPDATE oc_ocfilter_setting SET value = '1' WHERE `key` IN ('special_price', 'special_price_consider_special', 'special_manufacturer', 'special_discount', 'special_newest', 'special_stock');
UPDATE oc_ocfilter_setting SET value = '2' WHERE `key` = 'special_newest_interval';
UPDATE oc_ocfilter_setting SET value = 'month' WHERE `key` = 'special_newest_period';
-- без шкали під повзунком ціни; заголовок модуля
UPDATE oc_ocfilter_setting SET value = '0' WHERE `key` = 'slider_pips';
UPDATE oc_ocfilter_setting SET value = '{"1":"Фільтри"}' WHERE `key` = 'module_heading_title';
-- власний мобільний режим модуля вимкнено: на телефоні фільтри вже у висувній панелі каталогу
UPDATE oc_ocfilter_setting SET value = '0' WHERE `key` = 'mobile_max_width';

-- службові атрибути картки товару (група «Вкладки товару») — не фільтри
UPDATE oc_ocfilter_filter SET status = 0 WHERE source = 2 AND filter_id IN (SELECT attribute_id FROM oc_attribute WHERE attribute_group_id = 2);
-- «Країна виробництва» в макеті не фільтрується
UPDATE oc_ocfilter_filter SET status = 0 WHERE source = 2 AND filter_id IN (SELECT attribute_id FROM oc_attribute_description WHERE name LIKE 'Країна%');

-- модуль у колонці «ліворуч» макетів: Категорія, Пошук, Сторінка виробника; акції — на макеті «Категорія»
INSERT INTO oc_layout_route (layout_id, store_id, route) SELECT 3, 0, 'product/special' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_layout_route WHERE route = 'product/special');
DELETE FROM oc_layout_module WHERE code = 'ocfilter';
INSERT INTO oc_layout_module (layout_id, code, position, sort_order)
  SELECT layout_id, 'ocfilter', 'column_left', 1 FROM oc_layout_route WHERE route IN ('product/category', 'product/search', 'product/manufacturer/info') AND store_id = 0;

-- «Знижка», «Новинка», «Наявність» — унизу списку, як блок «Позначки» в макеті
UPDATE oc_ocfilter_setting SET value = '90' WHERE `key` = 'special_discount_sort_order';
UPDATE oc_ocfilter_setting SET value = '91' WHERE `key` = 'special_newest_sort_order';
UPDATE oc_ocfilter_setting SET value = '92' WHERE `key` = 'special_stock_sort_order';

-- скинути кеш модуля, щоб нові налаштування підхопились одразу
TRUNCATE TABLE oc_ocfilter_cache;

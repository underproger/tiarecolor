<?php
// те саме, що sql/update-18.sql; виконує system/library/tiarecolor/updates.php
return array(
	'title' => '№18 від 29.12.2026: фото товарів і відтінків, об’єми й відтінки однією карткою, демо-товари приховано',
	'sql'   => <<<'TIARECOLOR_SQL'
-- Tiarecolor, оновлення 18 (29.12.2026)
-- Спершу розпакувати архів з файлами в корінь сайту, потім виконати цей файл у phpMyAdmin (вкладка «Імпорт»).
-- Повторний запуск нічого не псує: фото ставляться лише туди, де їх немає, групи й відтінки не дублюються.
SET NAMES utf8mb4;

-- 1. Фото товарів (портал Pettenon, за штрихкодом)
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-maska-dlia-rekonstruktsii-volossia-1000-ml-8032947866458.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866458');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-maska-dlia-rekonstruktsii-volossia-300-ml-8032947866441.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866441');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-filer-dlia-rekonstruktsii-volossia-150-ml-8032947866465.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866465');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-filer-sprei-dlia-rekonstruktsii-volossia-150-ml-8032947866472.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866472');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-shampun-dlia-rekonstruktsii-volossia-1000-ml-8032947866434.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866434');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/botolife-shampun-dlia-rekonstruktsii-volossia-300-ml-8032947866427.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866427');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-color-zoom-krem-farba.webp', date_modified = NOW() WHERE image = '' AND model IN ('COLORZOOM-10-MIN-KREM-FARBA-DLIA-VOLOSSIA-100-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-no-yellow-color-krem-farba.webp', date_modified = NOW() WHERE image = '' AND model IN ('ANTI-YELLOW-KREM-FARBA', 'NO-YELLOW-TONER-100-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-toner-chystyi-vidtinok-500-ml-8008277765730.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765730');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-color-mask-9-vidtinkiv.webp', date_modified = NOW() WHERE image = '' AND model IN ('COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-oro-therapy-color-keratin.webp', date_modified = NOW() WHERE image = '' AND model IN ('KERATIN-ORO-PURO-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'KERATIN-ORO-PURO-MIKSTON-100-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-hel-fliuid-ekstremalnoi-fiksatsii-250-ml-8008277765334.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765334');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-pasta-elastychna-matova-100-ml-8008277764580.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764580');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-krem-dlia-lokoniv-200-ml-8008277765341.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765341');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-mus-dlia-lokoniv-300-ml-8008277764597.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764597');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-mus-dlia-obiemu-300-ml-8008277764566.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764566');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-mus-ekstrasylnoi-fiksatsii-300-ml-8008277764504.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764504');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-ridki-krystaly-dlia-blysku-100-ml-8008277765532.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765532');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-krem-rozhladzhuiuchyi-proty-pushinnia-195-ml-8008277765365.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765365');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-sprei-ekstrasylnoi-fiksatsii-500-ml-8008277764511.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764511');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-sprei-ekstrasylnoi-fiksatsii-750-ml-8008277764528.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764528');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-termozakhysnyi-sprei-z-fiksuiuchym-efektom-300-ml-8008277764535.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764535');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fantouch-visk-fiksuiuchyi-dlia-blysku-100-ml-8008277764573.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277764573');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fiber-fix-0-vidnovliuiuchyi-sprei-pered-khimichnymy-protsedu-8008277762210.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762210');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fiber-fix-1-vidnovliuiuchyi-proteinovyi-kompleks-300-ml-8008277762227.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762227');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fiber-fix-2-zasib-z-kyslym-ph-dlia-fiksatsii-koloru-1000-ml-8008277762234.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762234');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fiber-fix-3-bond-shampun-dlia-fiksatsii-ta-stabilizatsii-kol-8008277762241.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762241');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-glow-glossy-tonery.webp', date_modified = NOW() WHERE image = '' AND model IN ('GLOW-GLOSSY-DEMIPERMANENTNYI-TONER-60-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/keraterm-maska-dlia-rekonstruktsii-poshkodzhenoho-volossia-1-8032947865819.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865819');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/keraterm-maska-dlia-rekonstruktsii-poshkodzhenoho-volossia-3-8032947865802.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865802');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/keraterm-sprei-dlia-rekonstruktsii-poshkodzhenoho-volossia-2-8032947865826.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865826');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/keraterm-shampun-dlia-rekonstruktsii-poshkodzhenoho-volossia-8032947863747.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947863747');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/keraterm-shampun-dlia-rekonstruktsii-poshkodzhenoho-volossia-8032947863822.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947863822');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/antyzhovtyi-osvitliuiuchyi-blakytnyi-poroshok-v-oryhinalnii-8008277761022.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277761022');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/antyzhovtyi-osvitliuiuchyi-fioletovyi-poroshok-v-oryhinalnii-8008277761039.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277761039');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-red-wonder-shampun-dlia-neitralizatsii-chervonoho-vidtink-8008277765488.webp', date_modified = NOW() WHERE image = '' AND model IN ('NO-RED-WONDER-SHAMPUN-DLIA-NEITRALIZATSII-CHERVONOHO-VID');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-neitralizatsii-chervonoho-vidtinku-350-ml-8008277765471.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765471', '2077849510012');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/losion-proty-vypadannia-volossia-12-10-ml-8008277762586.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762586');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/losion-proty-vypadannia-volossia-150-ml-8008277762579.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762579');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/skrab-dlia-shkiry-holovy-195-ml-8008277762548.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762548');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-chutlyvoi-shkiry-holovy-1000-ml-8008277762623.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762623');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-chutlyvoi-shkiry-holovy-350-ml-8008277762616.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762616');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/vitamins-energy-shampun-proty-vypadannia-volossia-350-ml-8008277762555.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762555');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/vitamins-energy-shampun-proty-vypadannia-volossia-1000-ml-8008277762562.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762562');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-proty-zhyrnoi-shkiry-holovy-1000-ml-8008277762609.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762609');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-proty-zhyrnoi-shkiry-holovy-350-ml-8008277762593.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762593');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-maska-antypomarancheva-1000-ml-8008277765457.webp', date_modified = NOW() WHERE image = '' AND model IN ('WONDER-COLOR-LOCKER-MASKA-ANTYPOMARANCHEVA-1000-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-maska-antypomarancheva-350-ml-8008277765440.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765440');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-shampun-antypomaranchevyi-1000-ml-8008277765433.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765433');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-shampun-antypomaranchevyi-350-ml-8008277765426.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765426');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-zvolozhuiuchyi-eliksyr-dlia-blysku-100-ml-8008277762722.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762722');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nezmyvnyi-kondytsioner-dlia-intensyvnoho-zvolozhennia-ta-bly-8008277762746.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762746');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-intensyvnoho-zvolozhennia-ta-rekonstruktsi-8008277762692.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762692');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-intensyvnoho-zvolozhennia-ta-rekonstruktsi-8008277762685.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762685');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-krem-ushchilniuiuchyi-dlia-vidnovlennia-struktury-far-8008277762463.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762463');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-krem-ushchilniuiuchyi-dlia-vidnovlennia-struktury-far-8008277762470.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762470');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-maska-antyzhovta-1000-ml-8008277762098.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762098');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-maska-antyzhovta-350-ml-8008277762081.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762081');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-maska-antyzhovta-100-ml-8008277762074.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762074');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-100-ml-8008277765860.webp', date_modified = NOW() WHERE image = '' AND model IN ('MASKA-DLIA-INTENSYVNOHO-ZVOLOZHENNIA-SUKHOHO-VOLOSSIA-10');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-1000-m-8008277762715.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762715');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-350-ml-8008277762708.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762708');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nezmyvnyi-sprei-molochko-dlia-vidnov-i-zakhystu-farbovanoho-8008277762487.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762487');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/sprei-dlia-rekonstruktsii-zvolozhennia-ta-blysku-150-ml-8008277762760.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762760');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/sprei-molochko-dlia-zvolozhennia-rekonstruktsii-ta-blysku-be-8008277762753.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762753');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-tryfaznyi-intensyvno-zvolozhuiuchyi-sprei-165-ml-8008277000572.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277000572');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-shampun-antyzhovtyi-1000-ml-8008277762067.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762067');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-color-locker-shampun-antyzhovtyi-350-ml-8008277762050.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762050');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-100-8008277765853.webp', date_modified = NOW() WHERE image = '' AND model IN ('SHAMPUN-DLIA-INTENSYVNOHO-ZVOLOZHENNIA-SUKHOHO-VOLOSSIA');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-1000-8008277762678.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762678');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-intensyvnoho-zvolozhennia-sukhoho-volossia-350-8008277762661.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762661');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-farbovanoho-volossia-iakyi-zberihaie-nasychenyi-8008277762449.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762449');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-farbovanoho-volossia-iakyi-zberihaie-nasychenyi-8008277762456.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762456');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-curly-zasib-dlia-poperednoi-obrobky-kucheriavoho-volo-8008277766041.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766041');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-miakosti-i-pruzhnosti-lokoniv-kucheriavoho-8008277766065.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766065');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-miakosti-i-pruzhnosti-lokoniv-kucheriavoho-8008277766058.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766058');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-poshkodzhenoho-porystoho-ta-sukhoho-kucheriavoho-8008277765983.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765983');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-poshkodzhenoho-porystoho-ta-sukhoho-kucheriavoho-8008277765976.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765976');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nezmyvnyi-kondytsioner-dlia-kucheriavoho-volossia-1000-ml-8008277766010.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766010');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nezmyvnyi-kondytsioner-dlia-kucheriavoho-volossia-300-ml-8008277766003.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766003');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/sprei-dlia-miakosti-i-pruzhnosti-lokoniv-kucheriavoho-voloss-8008277765990.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277765990');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-miakosti-i-pruzhnosti-lokoniv-kucheriavoho-volo-8008277766027.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766027');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-smooth-maska-vypriamliaiucha-1000-ml-8008277766379.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766379');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-smooth-maska-vypriamliaiucha-500-ml-8008277766362.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766362');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-smooth-syrovatka-zakhysna-vypriamliaiucha-100-ml-8008277766386.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766386');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-smooth-shampun-vypriamliaiuchyi-1000-ml-8008277766355.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766355');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-smooth-shampun-vypriamliaiuchyi-350-ml-8008277766348.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766348');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-obiemu-1000-ml-8008277766201.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766201');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-obiemu-350-ml-8008277766195.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766195');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-obiemu-1000-ml-8008277766188.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766188');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-obiemu-350-ml-8008277766171.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766171');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-chastoho-zastosuvannia-1000-ml-8008277766249.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766249');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-chastoho-zastosuvannia-350-ml-8008277766232.webp', date_modified = NOW() WHERE image = '' AND model IN ('8003279796232');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-frequent-shampun-dlia-chastoho-zastosuvannia-1000-ml-8008277766225.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766225');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/wonder-frequent-shampun-dlia-chastoho-zastosuvannia-350-ml-8008277766218.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277766218');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-dvofaznyi-zvolozhuiuchyi-sprei-150-ml-8032947869930.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947869930');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-termozakhysnyi-krem-150-ml-8008277760254.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760254');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-maska-antyzhovta-1000-ml-8032947863853.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947863853');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-maska-antyzhovta-100-ml-8032947868636.webp', date_modified = NOW() WHERE image = '' AND model IN ('2005705530010');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-maska-antyzhovta-350-ml-8032947863846.webp', date_modified = NOW() WHERE image = '' AND model IN ('2005703610011');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-mus-kondytsioner-250-ml-8032947869947.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947869947');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-shampun-antyzhovtyi-vegan-350-ml-8032947861460.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861460');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-shampun-antyzhovtyi-1000-ml-8032947861477.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861477');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-shampun-antyzhovtyi-100-ml-8032947868629.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947868629');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-stabilizator-neitralizator-dlia-biozavyvky-1000-ml-8008277764238.webp', date_modified = NOW() WHERE image = '' AND model IN ('2005702150013');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-universalna-biozavyvka-bez-amiaku-500-ml-8008277764221.webp', date_modified = NOW() WHERE image = '' AND model IN ('2005702160012');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-dvofaznyi-sprei-z-keratynom-i-koloidnym-zolotom-8008277762821.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762821');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-zakhysnyi-parfumovanyi-sprei-100-ml-8008277762852.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762852');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-krem-dlia-ruk-100-ml-8008277762845.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762845');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-nezmyvnyi-krem-dlia-rekonstruktsii-volossia-200-8008277762838.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762838');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-maska-z-zolotom-1000-ml-8008277762807.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762807');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-maska-z-zolotom-300-ml-8008277762791.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762791');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-fliuid-z-zolotom-100-ml-8008277762814.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762814');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/oro-therapy-shampun-z-zolotom-1000-ml-8008277762784.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277762784');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-okysnyk-antyzhovtyi-1-5-1000-ml-8008277760827.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760827');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-okysnyk-antyzhovtyi-7-5-1000-ml-8008277760834.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760834');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-chornyi-osvitliuiuchyi-krem-z-efektom-sribla-500-h-8008277760841.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760841');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-color-krem-farba.webp', date_modified = NOW() WHERE image = '' AND model IN ('FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'FANOLA-MIKSTON-100-ML', 'FANOLA-TONER-100-ML');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-12-1000-ml-8008277764085.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947864706');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-12-150-ml-8008277764122.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865208');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-3-150-ml-8008277764092.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865178');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-6-150-ml-8008277764108.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865185');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-9-1000-ml-8008277764078.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947864690');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/gold-okysnyk-9-150-ml-8008277784115.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947865192');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/no-yellow-violet-osvitliuiuchyi-krem-8032947866243.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866243');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-krem-barier-dlia-zakhystu-shkiry-150-ml-8032947861897.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861897');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-krem-dlia-vydalennia-farby-zi-shkiry-150-ml-8032947868148.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947862764');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/krem-aktyvator-1-05-300-ml-8032947861675.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861675');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/krem-aktyvator-1-05-1000-ml-8032947861606.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861606');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-12-1000-ml-8032947861644.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861644');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-12-300-ml-8032947861712.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861712');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-3-1000-ml-8032947861613.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861613');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-3-300-ml-8032947861682.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861682');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-6-1000-ml-8032947861620.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861620');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-6-300-ml-8032947861699.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861699');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-9-1000-ml-8032947861637.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861637');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/okysnyk-9-300-ml-8032947861705.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947861705');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/poroshok-antyzhovtyi-9-toniv-500-ml-8032947868247.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947868247');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/poroshok-dlia-osvitlennia-z-keratynom-blakytnyi-500-ml-8008277763378.webp', date_modified = NOW() WHERE image = '' AND model IN ('2005698890016');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nutry-care-vidnovliuiuchyi-krem-dlia-posichenykh-kinchykiv-1-8008277760612.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760612');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nutry-care-dvofaznyi-sprei-z-keratynom-i-molochnymy-proteina-8008277760582.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760582');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nutry-care-zasib-dlia-ekspres-vidnovlennia-z-keratynom-i-oli-8008277760605.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760605');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-dlia-sukhoho-volossia-1000-ml-8008277760544.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760544');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/kondytsioner-nezmyvnyi-dlia-sukhoho-volossia-300-ml-8008277760575.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760575');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-sukhoho-volossia-1500-ml-8008277760568.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760568');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/maska-dlia-sukhoho-volossia-500-ml-8008277760551.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760551');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/nutry-care-sprei-10-funktsii-dlia-sukhoho-volossia-200-ml-8008277760599.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277760599');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-sukhoho-volossia-10000-ml-8008277760636.webp', date_modified = NOW() WHERE image = '' AND model IN ('2057863300011');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/shampun-dlia-sukhoho-volossia-350-ml-8008277760513.webp', date_modified = NOW() WHERE image = '' AND model IN ('2057863690013');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-neitralizator-dlia-khimichnoi-zavyvky-universalnyi-10-8032947866571.webp', date_modified = NOW() WHERE image = '' AND model IN ('8032947866571');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/fanola-p1s-khimichna-zavyvka-dlia-volossia-iake-vazhko-zavyt-8032947866557.webp', date_modified = NOW() WHERE image = '' AND model IN ('2057864870018');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-maska-z-oliieiu-makadamii-ta-kolahenom-500-ml-8008277170732.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170732');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-sprei-z-oliieiu-makadamii-ta-kolahenom-200-ml-8008277170763.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170763');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-fliuid-z-oliieiu-makadamii-ta-kolahenom-100-ml-8008277170770.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170770');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-shampun-z-oliieiu-makadamii-ta-kolahenom-1000-ml-8008277170718.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170718');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-dvofaznyi-restrukturuiuchyi-sprei-z-oliieiu-arhany-t-8008277170602.webp', date_modified = NOW() WHERE image = '' AND model IN ('2077788210011');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-restrukturuiucha-maska-z-oliieiu-arhany-ta-keratynom-8008277170596.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170596');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-restrukturuiucha-maska-z-oliieiu-arhany-ta-keratynom-8008277170589.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170589');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-restrukturuiuchyi-fliuid-z-oliieiu-arhany-ta-keratyn-8008277170619.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170619');
UPDATE oc_product SET image = 'catalog/tiarecolor/products/rr-line-restrukturuiuchyi-shampun-z-oliieiu-arhany-ta-keraty-8008277170572.webp', date_modified = NOW() WHERE image = '' AND model IN ('8008277170572');

-- 2. Фото відтінків: пасма фарб і тонерів, туби масок Color Mask
-- COLORZOOM 10 min Крем-фарба для волосся, 100 мл: 28
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN '1/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-1-0-8008277761312.webp'
  WHEN '10/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-10-0-8008277761398.webp'
  WHEN '10/01' THEN 'catalog/tiarecolor/products/fanola-color-zoom-10-01-8008277762326.webp'
  WHEN '10/3' THEN 'catalog/tiarecolor/products/fanola-color-zoom-10-3-8008277762333.webp'
  WHEN '3/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-3-0-8008277761329.webp'
  WHEN '4/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-4-0-8008277761336.webp'
  WHEN '4/5' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-5-8008277761480.webp'
  WHEN '4/71' THEN 'catalog/tiarecolor/products/fanola-color-zoom-4-71-8008277761428.webp'
  WHEN '5/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-5-0-8008277761343.webp'
  WHEN '5/11' THEN 'catalog/tiarecolor/products/fanola-color-zoom-5-11-8008277762296.webp'
  WHEN '5/4' THEN 'catalog/tiarecolor/products/fanola-color-zoom-5-4-8008277761466.webp'
  WHEN '5/7' THEN 'catalog/tiarecolor/products/fanola-color-zoom-5-7-8008277761510.webp'
  WHEN '6/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-6-0-8008277761350.webp'
  WHEN '6/01' THEN 'catalog/tiarecolor/products/fanola-color-zoom-6-01-8008277761404.webp'
  WHEN '6/3' THEN 'catalog/tiarecolor/products/fanola-color-zoom-6-3-8008277761442.webp'
  WHEN '6/6' THEN 'catalog/tiarecolor/products/fanola-color-zoom-6-6-8008277761503.webp'
  WHEN '6/71' THEN 'catalog/tiarecolor/products/fanola-color-zoom-6-71-8008277761435.webp'
  WHEN '7/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-7-0-8008277761367.webp'
  WHEN '7/11' THEN 'catalog/tiarecolor/products/fanola-color-zoom-7-11-8008277762302.webp'
  WHEN '7/4' THEN 'catalog/tiarecolor/products/fanola-color-zoom-7-4-8008277761473.webp'
  WHEN '7/66' THEN 'catalog/tiarecolor/products/fanola-color-zoom-7-66-8008277762340.webp'
  WHEN '7/7' THEN 'catalog/tiarecolor/products/fanola-color-zoom-7-7-8008277761527.webp'
  WHEN '8/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-8-0-8008277761374.webp'
  WHEN '8/01' THEN 'catalog/tiarecolor/products/fanola-color-zoom-8-01-8008277761411.webp'
  WHEN '8/3' THEN 'catalog/tiarecolor/products/fanola-color-zoom-8-3-8008277761459.webp'
  WHEN '9/0' THEN 'catalog/tiarecolor/products/fanola-color-zoom-9-0-8008277761381.webp'
  WHEN '9/11' THEN 'catalog/tiarecolor/products/fanola-color-zoom-9-11-8008277762319.webp'
  WHEN 'CLEAR' THEN 'catalog/tiarecolor/products/fanola-color-zoom-clear-8008277761534.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'COLORZOOM-10-MIN-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
-- ANTI-YELLOW Крем-фарба: 6
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN '10 ICE' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-10-ice-8032947866274.webp'
  WHEN '8 ICE' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-8-ice-8032947866250.webp'
  WHEN '9 ICE' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-9-ice-8032947866267.webp'
  WHEN 'ML.00 ANTI-YELLOW мульти суперосвітл' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-ml-00-8032947866496.webp'
  WHEN 'S.1202 ANTI-YELLOW суперосвітл' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-s-1202-8032947866281.webp'
  WHEN 'S.1322 ANTI-YELLOW суперосвітл' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-s-1322-8032947866298.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'ANTI-YELLOW-KREM-FARBA';
-- COLOR MASK Маска тонуюча для живлення та зволоження, 200 мл: 9
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN 'виключно чорна' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760865.webp'
  WHEN 'зелена' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760940.webp'
  WHEN 'золота аура' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760889.webp'
  WHEN 'мідний потік' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760896.webp'
  WHEN 'рожевий цукор' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760926.webp'
  WHEN 'синій океан' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760933.webp'
  WHEN 'фіолетовий шовк' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760919.webp'
  WHEN 'червона пристрасть' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760902.webp'
  WHEN 'чуттєвий шоколад' THEN 'catalog/tiarecolor/products/fanola-color-mask-8008277760872.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN';
-- Keratin Oro Puro Крем-фарба для волосся, 100 мл: 66
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN '1.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-1-0-8032947864249.webp'
  WHEN '1.10' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-1-10-8032947864355.webp'
  WHEN '10.0 Extra blond platinum' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-0extra-8032947864577.webp'
  WHEN '10.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-0-8032947864324.webp'
  WHEN '10.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-00-8032947868087.webp'
  WHEN '10.1 Extra blond platinum ash' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-1extra-8032947864584.webp'
  WHEN '10.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-1-8032947864416.webp'
  WHEN '10.13 Extra blond platinum ash' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-13extra-8032947866069.webp'
  WHEN '10.21' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-21-8032947868131.webp'
  WHEN '10.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-10-3-8032947864508.webp'
  WHEN '11.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-11-0-8032947864614.webp'
  WHEN '11.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-11-1-8032947864621.webp'
  WHEN '11.7' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-11-7-8032947864638.webp'
  WHEN '3.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-3-0-8032947864256.webp'
  WHEN '4.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-0-8032947864263.webp'
  WHEN '4.14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-14-8032947860272.webp'
  WHEN '4.2' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-2-8032947864331.webp'
  WHEN '4.5' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-5-8008277761480.webp'
  WHEN '5.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-0-8032947864270.webp'
  WHEN '5.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-00-8032947868032.webp'
  WHEN '5.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-1-8032947864362.webp'
  WHEN '5.14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-14-8032947864430.webp'
  WHEN '5.2' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-2-8032947864348.webp'
  WHEN '5.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-3-8032947864454.webp'
  WHEN '5.5' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-5-8032947864546.webp'
  WHEN '5.6' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-6-8032947864553.webp'
  WHEN '5.606' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-5-606-8032947866021.webp'
  WHEN '6.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-0-8032947864287.webp'
  WHEN '6.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-00-8032947868049.webp'
  WHEN '6.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-1-8032947864379.webp'
  WHEN '6.13' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-13-8032947865017.webp'
  WHEN '6.14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-14-8032947864447.webp'
  WHEN '6.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-3-8032947864461.webp'
  WHEN '6.31' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-31-8032947863532.webp'
  WHEN '6.34' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-34-8032947861736.webp'
  WHEN '6.46' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-46-8032947864515.webp'
  WHEN '6.5' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-5-8032947868124.webp'
  WHEN '6.6' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-6-8032947864560.webp'
  WHEN '6.606' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-6-606-8032947866038.webp'
  WHEN '7.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-0-8032947864294.webp'
  WHEN '7.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-00-8032947868056.webp'
  WHEN '7.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-1-8032947864386.webp'
  WHEN '7.13' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-13-8032947865024.webp'
  WHEN '7.14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-14-8032947866052.webp'
  WHEN '7.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-3-8032947864478.webp'
  WHEN '7.31' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-31-8032947863549.webp'
  WHEN '7.34' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-34-8032947861750.webp'
  WHEN '7.4' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-4-8032947864522.webp'
  WHEN '7.606' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-7-606-8032947866045.webp'
  WHEN '8.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-0-8032947864300.webp'
  WHEN '8.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-00-8032947868063.webp'
  WHEN '8.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-1-8032947864393.webp'
  WHEN '8.13' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-13-8032947865031.webp'
  WHEN '8.14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-14-8032947868100.webp'
  WHEN '8.21' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-21-8032947868018.webp'
  WHEN '8.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-3-8032947864485.webp'
  WHEN '8.31' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-31-8032947863556.webp'
  WHEN '8.34' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-34-8032947861767.webp'
  WHEN '8.4' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-8-4-8032947868117.webp'
  WHEN '9.0' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-0-8032947864317.webp'
  WHEN '9.00' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-00-8032947868070.webp'
  WHEN '9.1' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-1-8032947864409.webp'
  WHEN '9.13' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-13-8032947865048.webp'
  WHEN '9.21' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-21-8032947868025.webp'
  WHEN '9.3' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-3-8032947864492.webp'
  WHEN '9.31' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-9-31-8032947863563.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'KERATIN-ORO-PURO-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
-- Keratin Oro Puro Мікстон, 100 мл: 4
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN 'BLUE синій' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-blue-8032947866076.webp'
  WHEN 'RED червоний' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-red-8032947866083.webp'
  WHEN 'SILVER срібло' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-silver-8032947866090.webp'
  WHEN 'VIOLET фіолет' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-violet-8032947866106.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'KERATIN-ORO-PURO-MIKSTON-100-ML';
-- GLOW GLOSSY Деміперманентний тонер, 60 мл: 23
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN '10.0' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-10-0-8008277766744.webp'
  WHEN '10.1' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-10-1-8008277766782.webp'
  WHEN '10.3' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-10-3-8008277766812.webp'
  WHEN '4.0' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-4-0-8008277766713.webp'
  WHEN '4.1' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-4-1-8008277766751.webp'
  WHEN '5.18' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-5-18-8008277766874.webp'
  WHEN '5.62' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-5-62-8008277766881.webp'
  WHEN '6.0' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-6-0-8008277766720.webp'
  WHEN '6.1' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-6-1-8008277766768.webp'
  WHEN '6.14' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-6-14-8008277766836.webp'
  WHEN '6.3' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-6-3-8008277766799.webp'
  WHEN '6.6' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-6-6-8008277766850.webp'
  WHEN '7.4' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-7-4-8008277766829.webp'
  WHEN '8.0' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-8-0-8008277766737.webp'
  WHEN '8.1' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-8-1-8008277766775.webp'
  WHEN '8.14' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-8-14-8008277766843.webp'
  WHEN '8.3' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-8-3-8008277766805.webp'
  WHEN 'T.02' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-t-02-8008277765693.webp'
  WHEN 'T.11' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-t-11-8008277765709.webp'
  WHEN 'T.12' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-8-3-t-12-8008277765716.webp'
  WHEN 'T.21' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-t-21-8008277765686.webp'
  WHEN 'T.41' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-t-41-8008277765723.webp'
  WHEN 'РОЖЕВИЙ' THEN 'catalog/tiarecolor/products/fanola-glow-glossy-t-rose-8008277766867.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'GLOW-GLOSSY-DEMIPERMANENTNYI-TONER-60-ML';
-- NO YELLOW Тонер, 100 мл: 1
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN 'VIOLET фіолетовий' THEN 'catalog/tiarecolor/products/fanola-no-yellow-color-t-vio-8032947869305.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'NO-YELLOW-TONER-100-ML';
-- Fanola Мікстон, 100 мл: 5
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN 'жовтий Giallo' THEN 'catalog/tiarecolor/products/fanola-color-yellow-8032947860692.webp'
  WHEN 'нейтральний Neutro' THEN 'catalog/tiarecolor/products/fanola-color-neutral-8032947860661.webp'
  WHEN 'синій Blue' THEN 'catalog/tiarecolor/products/fanola-color-blue-8032947860685.webp'
  WHEN 'срібло Argento' THEN 'catalog/tiarecolor/products/fanola-color-silver-8032947860678.webp'
  WHEN 'червоний Rosso' THEN 'catalog/tiarecolor/products/fanola-color-red-8032947860708.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'FANOLA-MIKSTON-100-ML';
-- Fanola Стійка крем-фарба для волосся, 100 мл: 91
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN '1/0' THEN 'catalog/tiarecolor/products/fanola-color-1-0-8032947860012.webp'
  WHEN '1/10' THEN 'catalog/tiarecolor/products/fanola-color-1-10-8032947860180.webp'
  WHEN '10/0' THEN 'catalog/tiarecolor/products/fanola-color-10-0-8032947860715.webp'
  WHEN '10/00' THEN 'catalog/tiarecolor/products/fanola-color-10-00-8032947867110.webp'
  WHEN '10/03' THEN 'catalog/tiarecolor/products/fanola-color-10-03-8032947860722.webp'
  WHEN '10/1' THEN 'catalog/tiarecolor/products/fanola-color-10-1-8032947860753.webp'
  WHEN '10/11' THEN 'catalog/tiarecolor/products/fanola-color-10-11-8032947863075.webp'
  WHEN '10/14' THEN 'catalog/tiarecolor/products/fanola-color-10-14-8032947860784.webp'
  WHEN '10/2F' THEN 'catalog/tiarecolor/products/fanola-color-10-2f-8032947863624.webp'
  WHEN '10/3' THEN 'catalog/tiarecolor/products/fanola-color-10-3-8032947860807.webp'
  WHEN '11/0' THEN 'catalog/tiarecolor/products/fanola-color-11-0-8032947860623.webp'
  WHEN '11/1' THEN 'catalog/tiarecolor/products/fanola-color-11-1-8032947860630.webp'
  WHEN '11/13' THEN 'catalog/tiarecolor/products/fanola-color-11-13-8032947860647.webp'
  WHEN '11/7' THEN 'catalog/tiarecolor/products/fanola-color-11-7-8032947860821.webp'
  WHEN '12/0' THEN 'catalog/tiarecolor/products/fanola-color-12-0-8032947863228.webp'
  WHEN '12/1' THEN 'catalog/tiarecolor/products/fanola-color-12-1-8032947863235.webp'
  WHEN '12/13' THEN 'catalog/tiarecolor/products/fanola-color-12-13-8032947863259.webp'
  WHEN '12/2' THEN 'catalog/tiarecolor/products/fanola-color-12-2-8032947863242.webp'
  WHEN '12/7' THEN 'catalog/tiarecolor/products/fanola-color-12-7-8032947863266.webp'
  WHEN '3/0' THEN 'catalog/tiarecolor/products/fanola-color-3-0-8032947860029.webp'
  WHEN '4/0' THEN 'catalog/tiarecolor/products/fanola-color-4-0-8032947860036.webp'
  WHEN '4/00' THEN 'catalog/tiarecolor/products/fanola-color-4-00-8032947867059.webp'
  WHEN '4/03' THEN 'catalog/tiarecolor/products/fanola-color-4-03-8032947860098.webp'
  WHEN '4/14' THEN 'catalog/tiarecolor/products/fanola-oro-therapy-color-4-14-8032947860272.webp'
  WHEN '4/22' THEN 'catalog/tiarecolor/products/fanola-color-4-22-8032947863082.webp'
  WHEN '4/29' THEN 'catalog/tiarecolor/products/fanola-color-4-29-8032947863105.webp'
  WHEN '4/5' THEN 'catalog/tiarecolor/products/fanola-color-4-5-8032947860555.webp'
  WHEN '4/6' THEN 'catalog/tiarecolor/products/fanola-color-4-6-8032947860838.webp'
  WHEN '4/66' THEN 'catalog/tiarecolor/products/fanola-color-4-66-8032947863143.webp'
  WHEN '5/0' THEN 'catalog/tiarecolor/products/fanola-color-5-0-8032947860043.webp'
  WHEN '5/00' THEN 'catalog/tiarecolor/products/fanola-color-5-00-8032947867066.webp'
  WHEN '5/03' THEN 'catalog/tiarecolor/products/fanola-color-5-03-8032947860104.webp'
  WHEN '5/1' THEN 'catalog/tiarecolor/products/fanola-color-5-1-8032947860746.webp'
  WHEN '5/11' THEN 'catalog/tiarecolor/products/fanola-color-5-11-8032947863020.webp'
  WHEN '5/14' THEN 'catalog/tiarecolor/products/fanola-color-5-14-8032947860289.webp'
  WHEN '5/2' THEN 'catalog/tiarecolor/products/fanola-color-5-2-8032947860333.webp'
  WHEN '5/22' THEN 'catalog/tiarecolor/products/fanola-color-5-22-8032947863099.webp'
  WHEN '5/29' THEN 'catalog/tiarecolor/products/fanola-color-5-29-8032947863112.webp'
  WHEN '5/3' THEN 'catalog/tiarecolor/products/fanola-color-5-3-8032947860340.webp'
  WHEN '5/46' THEN 'catalog/tiarecolor/products/fanola-color-5-46-8032947860531.webp'
  WHEN '5/5' THEN 'catalog/tiarecolor/products/fanola-color-5-5-8032947860562.webp'
  WHEN '5/6' THEN 'catalog/tiarecolor/products/fanola-color-5-6-8032947860593.webp'
  WHEN '5/66' THEN 'catalog/tiarecolor/products/fanola-color-5-66-8032947863150.webp'
  WHEN '6/0' THEN 'catalog/tiarecolor/products/fanola-color-6-0-8032947860050.webp'
  WHEN '6/00' THEN 'catalog/tiarecolor/products/fanola-color-6-00-8032947867073.webp'
  WHEN '6/03' THEN 'catalog/tiarecolor/products/fanola-color-6-03-8032947860111.webp'
  WHEN '6/1' THEN 'catalog/tiarecolor/products/fanola-color-6-1-8032947860197.webp'
  WHEN '6/11' THEN 'catalog/tiarecolor/products/fanola-color-6-11-8032947863037.webp'
  WHEN '6/14' THEN 'catalog/tiarecolor/products/fanola-color-6-14-8032947860296.webp'
  WHEN '6/2' THEN 'catalog/tiarecolor/products/fanola-color-6-2-8032947860791.webp'
  WHEN '6/29' THEN 'catalog/tiarecolor/products/fanola-color-6-29-8032947863129.webp'
  WHEN '6/3' THEN 'catalog/tiarecolor/products/fanola-color-6-3-8032947860357.webp'
  WHEN '6/34' THEN 'catalog/tiarecolor/products/fanola-color-6-34-8032947860395.webp'
  WHEN '6/44' THEN 'catalog/tiarecolor/products/fanola-color-6-44-8032947860500.webp'
  WHEN '6/46' THEN 'catalog/tiarecolor/products/fanola-color-6-46-8032947860548.webp'
  WHEN '6/5' THEN 'catalog/tiarecolor/products/fanola-color-6-5-8032947860579.webp'
  WHEN '6/6' THEN 'catalog/tiarecolor/products/fanola-color-6-6-8032947860609.webp'
  WHEN '6/66' THEN 'catalog/tiarecolor/products/fanola-color-6-66-8032947863167.webp'
  WHEN '7/0' THEN 'catalog/tiarecolor/products/fanola-color-7-0-8032947860067.webp'
  WHEN '7/00' THEN 'catalog/tiarecolor/products/fanola-color-7-00-8032947867080.webp'
  WHEN '7/03' THEN 'catalog/tiarecolor/products/fanola-color-7-03-8032947860128.webp'
  WHEN '7/1' THEN 'catalog/tiarecolor/products/fanola-color-7-1-8032947860203.webp'
  WHEN '7/11' THEN 'catalog/tiarecolor/products/fanola-color-7-11-8032947863044.webp'
  WHEN '7/14' THEN 'catalog/tiarecolor/products/fanola-color-7-14-8032947860302.webp'
  WHEN '7/29' THEN 'catalog/tiarecolor/products/fanola-color-7-29-8032947863136.webp'
  WHEN '7/3' THEN 'catalog/tiarecolor/products/fanola-color-7-3-8032947860364.webp'
  WHEN '7/34' THEN 'catalog/tiarecolor/products/fanola-color-7-34-8032947860401.webp'
  WHEN '7/43' THEN 'catalog/tiarecolor/products/fanola-color-7-43-8032947860487.webp'
  WHEN '7/44' THEN 'catalog/tiarecolor/products/fanola-color-7-44-8032947860517.webp'
  WHEN '7/6' THEN 'catalog/tiarecolor/products/fanola-color-7-6-8032947860616.webp'
  WHEN '7/66' THEN 'catalog/tiarecolor/products/fanola-color-7-66-8032947863174.webp'
  WHEN '8/0' THEN 'catalog/tiarecolor/products/fanola-color-8-0-8032947860074.webp'
  WHEN '8/00' THEN 'catalog/tiarecolor/products/fanola-color-8-00-8032947867097.webp'
  WHEN '8/03' THEN 'catalog/tiarecolor/products/fanola-color-8-03-8032947860135.webp'
  WHEN '8/1' THEN 'catalog/tiarecolor/products/fanola-color-8-1-8032947860210.webp'
  WHEN '8/11' THEN 'catalog/tiarecolor/products/fanola-color-8-11-8032947863051.webp'
  WHEN '8/14' THEN 'catalog/tiarecolor/products/fanola-color-8-14-8032947860760.webp'
  WHEN '8/2F' THEN 'catalog/tiarecolor/products/fanola-color-8-2f-8032947863587.webp'
  WHEN '8/3' THEN 'catalog/tiarecolor/products/fanola-color-8-3-8032947860371.webp'
  WHEN '8/34' THEN 'catalog/tiarecolor/products/fanola-color-8-34-8032947860418.webp'
  WHEN '8/43' THEN 'catalog/tiarecolor/products/fanola-color-8-43-8032947860494.webp'
  WHEN '8/44' THEN 'catalog/tiarecolor/products/fanola-color-8-44-8032947860524.webp'
  WHEN '9/0' THEN 'catalog/tiarecolor/products/fanola-color-9-0-8032947860081.webp'
  WHEN '9/00' THEN 'catalog/tiarecolor/products/fanola-color-9-0-8032947867103.webp'
  WHEN '9/03' THEN 'catalog/tiarecolor/products/fanola-color-9-03-8032947860142.webp'
  WHEN '9/1' THEN 'catalog/tiarecolor/products/fanola-color-9-1-8032947860227.webp'
  WHEN '9/11' THEN 'catalog/tiarecolor/products/fanola-color-9-11-8032947863068.webp'
  WHEN '9/14' THEN 'catalog/tiarecolor/products/fanola-color-9-14-8032947860777.webp'
  WHEN '9/2F' THEN 'catalog/tiarecolor/products/fanola-color-9-2f-8032947863617.webp'
  WHEN '9/3' THEN 'catalog/tiarecolor/products/fanola-color-9-3-8032947860388.webp'
  WHEN 'Фиолет' THEN 'catalog/tiarecolor/products/fanola-color-violet-8032947863273.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
-- Fanola Тонер, 100 мл: 1
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.image = CASE d.name
  WHEN 'ARGENTO' THEN 'catalog/tiarecolor/products/fanola-color-toner-8032947860906.webp'
  ELSE u.image END WHERE u.image = '' AND p.model = 'FANOLA-TONER-100-ML';
-- плашки кольорів Color Mask
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760926.webp', v.sort_order = 9000001 WHERE v.image = '' AND u.ean = '8008277760926';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760902.webp', v.sort_order = 9000002 WHERE v.image = '' AND u.ean = '8008277760902';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760896.webp', v.sort_order = 9000003 WHERE v.image = '' AND u.ean = '8008277760896';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760889.webp', v.sort_order = 9000004 WHERE v.image = '' AND u.ean = '8008277760889';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760940.webp', v.sort_order = 9000005 WHERE v.image = '' AND u.ean = '8008277760940';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760933.webp', v.sort_order = 9000006 WHERE v.image = '' AND u.ean = '8008277760933';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760919.webp', v.sort_order = 9000007 WHERE v.image = '' AND u.ean = '8008277760919';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760872.webp', v.sort_order = 9000008 WHERE v.image = '' AND u.ean = '8008277760872';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id SET v.image = 'catalog/tiarecolor/shades/fanola-color-mask-8008277760865.webp', v.sort_order = 9000009 WHERE v.image = '' AND u.ean = '8008277760865';
UPDATE oc_option_value v JOIN oc_tiarecolor_unit u ON u.option_value_id = v.option_value_id JOIN oc_product p ON p.product_id = u.product_id SET v.image = 'catalog/tiarecolor/shades/fanola-glow-glossy-t-rose.webp' WHERE v.image = '' AND u.ean = '8008277766867' AND p.model = 'GLOW-GLOSSY-DEMIPERMANENTNYI-TONER-60-ML';

-- 3. Об'єми одного товару — в одній картці (назви в таблицях різні, тому група вказана явно)
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Fanola No Red маска' FROM oc_product WHERE model IN ('8008277761671', '8008277761657', '8008277761633') ON DUPLICATE KEY UPDATE variant = 'Fanola No Red маска';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Fanola No Yellow шампунь' FROM oc_product WHERE model IN ('8032947861460', '8032947861477', '8032947868629') ON DUPLICATE KEY UPDATE variant = 'Fanola No Yellow шампунь';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'RR Line емульсія 1,05%' FROM oc_product WHERE model IN ('8008277762401', '8008277762418') ON DUPLICATE KEY UPDATE variant = 'RR Line емульсія 1,05%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'RR Line емульсія 3%' FROM oc_product WHERE model IN ('8008277170800', '8008277171203') ON DUPLICATE KEY UPDATE variant = 'RR Line емульсія 3%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'RR Line емульсія 6%' FROM oc_product WHERE model IN ('8008277170817', '8008277171210') ON DUPLICATE KEY UPDATE variant = 'RR Line емульсія 6%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'RR Line емульсія 9%' FROM oc_product WHERE model IN ('8008277170824', '8008277171227') ON DUPLICATE KEY UPDATE variant = 'RR Line емульсія 9%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'RR Line емульсія 12%' FROM oc_product WHERE model IN ('8008277170831', '8008277171234') ON DUPLICATE KEY UPDATE variant = 'RR Line емульсія 12%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Tiarecolor емульсія 1,5%' FROM oc_product WHERE model IN ('8586021441180', '8586021441159') ON DUPLICATE KEY UPDATE variant = 'Tiarecolor емульсія 1,5%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Tiarecolor емульсія 3%' FROM oc_product WHERE model IN ('8586021441197', '8586021441111') ON DUPLICATE KEY UPDATE variant = 'Tiarecolor емульсія 3%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Tiarecolor емульсія 6%' FROM oc_product WHERE model IN ('8586021441203', '8586021441128') ON DUPLICATE KEY UPDATE variant = 'Tiarecolor емульсія 6%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Tiarecolor емульсія 9%' FROM oc_product WHERE model IN ('8586021441210', '8586021441135') ON DUPLICATE KEY UPDATE variant = 'Tiarecolor емульсія 9%';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Tiarecolor Balance Expert шампунь' FROM oc_product WHERE model IN ('8586021441937', 'BALANCE-EXPERT-SHAMPUN-PROTY-ZHYRNOI-SHKIRY-HOLOVY-1000') ON DUPLICATE KEY UPDATE variant = 'Tiarecolor Balance Expert шампунь';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Be-color шампунь pH 5.5' FROM oc_product WHERE model IN ('SHAMPUN-Z-KERATYNOM-TA-KOLAHENOM-BE-COLOR-PH-5-5-300-ML', '8008277312200') ON DUPLICATE KEY UPDATE variant = 'Be-color шампунь pH 5.5';
INSERT INTO oc_tiarecolor_product (product_id, variant) SELECT product_id, 'Oyster порошок блакитний' FROM oc_product WHERE model IN ('8021694310048', '8021694015707') ON DUPLICATE KEY UPDATE variant = 'Oyster порошок блакитний';
UPDATE oc_product SET date_modified = NOW() WHERE model IN ('8008277761671', '8008277761657', '8008277761633', '8032947861460', '8032947861477', '8032947868629', '8008277762401', '8008277762418', '8008277170800', '8008277171203', '8008277170817', '8008277171210', '8008277170824', '8008277171227', '8008277170831', '8008277171234', '8586021441180', '8586021441159', '8586021441197', '8586021441111', '8586021441203', '8586021441128', '8586021441210', '8586021441135', '8586021441937', 'BALANCE-EXPERT-SHAMPUN-PROTY-ZHYRNOI-SHKIRY-HOLOVY-1000', 'SHAMPUN-Z-KERATYNOM-TA-KOLAHENOM-BE-COLOR-PH-5-5-300-ML', '8008277312200', '8021694310048', '8021694015707');

-- 4. Повтори з тим самим штрихкодом: лишається один рядок
-- антижовтий шампунь 350 мл (є «Vegan»), Sand (є відтінок SAND у Directa CRAZY), емульсії Tiarecolor 1000 мл (є NEW DESIGN),
-- Oyster 1,8 % (те саме, що «2 %», — там штрихкод і опис), другий блакитний порошок RR Line 500 мл
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE status = 1 AND model IN ('NO-YELLOW-SHAMPUN-ANTYZHOVTYI-350-ML', 'SAND-TEPLYI-PISOK-DIRECTA-CRAZY-TONUIUCHA-MASKA-150-ML', 'OKYSLIUVALNA-EMULSIIA-TIARECOLOR-1-5-1000-ML', 'OKYSLIUVALNA-EMULSIIA-TIARECOLOR-3-1000-ML', 'OKYSLIUVALNA-EMULSIIA-TIARECOLOR-6-1000-ML', 'OKYSLIUVALNA-EMULSIIA-TIARECOLOR-9-1000-ML', 'OKYSLIUVACH-OYSTER-6-VOL-OXY-CREAM-1-8-250-ML', 'OKYSLIUVACH-OYSTER-6-VOL-OXY-CREAM-1-8-1000-ML', '2077786790010');
UPDATE oc_product_description d JOIN oc_product p ON p.product_id = d.product_id SET d.name = REPLACE(d.name, 'Окислювач Oyster OXY CREAM 2 %', 'Окислювач Oyster 6 vol. OXY CREAM 1,8 %'), d.meta_title = REPLACE(d.meta_title, 'Окислювач Oyster OXY CREAM 2 %', 'Окислювач Oyster 6 vol. OXY CREAM 1,8 %') WHERE p.model IN ('8021694110006', '8021694110105');

-- 5. Мікстони й Directa NO YELLOW — відтінками однієї картки
-- Tiarecolor Мікстон, 60 мл
SET @m = (SELECT product_id FROM oc_product WHERE model = '8586021440978');
SET @o = (SELECT MIN(option_id) FROM oc_option_description WHERE name LIKE 'Відтінок%');
INSERT INTO oc_product_option (product_id, option_id, value, required) SELECT @m, @o, '', 1 FROM DUAL WHERE @m > 0 AND NOT EXISTS (SELECT 1 FROM oc_product_option WHERE product_id = @m AND option_id = @o);
SET @po = (SELECT product_option_id FROM oc_product_option WHERE product_id = @m AND option_id = @o LIMIT 1);
SET @s = (SELECT product_id FROM oc_product WHERE model = '8586021440978');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'синій');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'синій' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'синій') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'синій');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8586021440992');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'червоний' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8586021441005');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолетовий');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'фіолетовий' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолетовий') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолетовий');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8586021440985');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'жовтий' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
UPDATE oc_product SET ean = '', sku = '', quantity = (SELECT SUM(quantity) FROM oc_product_option_value WHERE product_id = @m), date_modified = NOW() WHERE product_id = @m;
UPDATE oc_product_description SET name = 'Tiarecolor Мікстон, 60 мл', meta_title = 'Tiarecolor Мікстон, 60 мл' WHERE product_id = @m;
UPDATE IGNORE oc_seo_url SET keyword = 'tiarecolor-mikston-60-ml' WHERE query = CONCAT('product_id=', @m) AND NOT EXISTS (SELECT 1 FROM (SELECT keyword FROM oc_seo_url WHERE keyword = 'tiarecolor-mikston-60-ml') t);
-- Perlacolor MIXtone
SET @m = (SELECT product_id FROM oc_product WHERE model = '8021694120791');
SET @o = (SELECT MIN(option_id) FROM oc_option_description WHERE name LIKE 'Відтінок%');
INSERT INTO oc_product_option (product_id, option_id, value, required) SELECT @m, @o, '', 1 FROM DUAL WHERE @m > 0 AND NOT EXISTS (SELECT 1 FROM oc_product_option WHERE product_id = @m AND option_id = @o);
SET @po = (SELECT product_option_id FROM oc_product_option WHERE product_id = @m AND option_id = @o LIMIT 1);
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694120791');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'ASH попелястий');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'ASH попелястий' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'ASH попелястий') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'ASH попелястий');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694120821');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'жовтий' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'жовтий');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = 'PERLACOLOR-MIXTONE-ZELENYI');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'зелений');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'зелений' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'зелений') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'зелений');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = 'PERLACOLOR-MIXTONE-ORANZH');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'оранж');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'оранж' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'оранж') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'оранж');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694120807');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'синій');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'синій' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'синій') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'синій');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694120845');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолет');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'фіолет' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолет') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'фіолет');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694120838');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'червоний' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'червоний');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
UPDATE oc_product SET ean = '', sku = '', quantity = (SELECT SUM(quantity) FROM oc_product_option_value WHERE product_id = @m), date_modified = NOW() WHERE product_id = @m;
UPDATE oc_product_description SET name = 'Perlacolor MIXtone', meta_title = 'Perlacolor MIXtone' WHERE product_id = @m;
UPDATE IGNORE oc_seo_url SET keyword = 'perlacolor-mixtone' WHERE query = CONCAT('product_id=', @m) AND NOT EXISTS (SELECT 1 FROM (SELECT keyword FROM oc_seo_url WHERE keyword = 'perlacolor-mixtone') t);
-- 
SET @m = (SELECT product_id FROM oc_product WHERE model = 'DIRECTA-OYSTER-TONUIUCHA-MASKA-250-ML');
SET @o = (SELECT MIN(option_id) FROM oc_option_description WHERE name LIKE 'Відтінок%');
INSERT INTO oc_product_option (product_id, option_id, value, required) SELECT @m, @o, '', 1 FROM DUAL WHERE @m > 0 AND NOT EXISTS (SELECT 1 FROM oc_product_option WHERE product_id = @m AND option_id = @o);
SET @po = (SELECT product_option_id FROM oc_product_option WHERE product_id = @m AND option_id = @o LIMIT 1);
SET @s = (SELECT product_id FROM oc_product WHERE model = '8021694124065');
INSERT INTO oc_option_value (option_id, image, sort_order) SELECT @o, '', 9000000 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_option_value_description WHERE option_id = @o AND name = 'NO YELLOW');
INSERT INTO oc_option_value_description (option_value_id, language_id, option_id, name) SELECT LAST_INSERT_ID(), l.language_id, @o, 'NO YELLOW' FROM oc_language l WHERE NOT EXISTS (SELECT 1 FROM (SELECT option_value_id FROM oc_option_value_description WHERE option_id = @o AND name = 'NO YELLOW') t);
SET @v = (SELECT MIN(option_value_id) FROM oc_option_value_description WHERE option_id = @o AND name = 'NO YELLOW');
INSERT INTO oc_product_option_value (product_option_id, product_id, option_id, option_value_id, quantity, subtract, price, price_prefix, points, points_prefix, weight, weight_prefix) SELECT @po, @m, @o, @v, p.quantity, 1, 0, '+', 0, '+', 0, '+' FROM oc_product p WHERE p.product_id = @s AND NOT EXISTS (SELECT 1 FROM oc_product_option_value x WHERE x.product_id = @m AND x.option_value_id = @v);
UPDATE oc_tiarecolor_unit SET product_id = @m, option_value_id = @v WHERE product_id = @s AND option_value_id = 0;
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE product_id = @s AND status = 1;
UPDATE oc_product SET ean = '', sku = '', quantity = (SELECT SUM(quantity) FROM oc_product_option_value WHERE product_id = @m), date_modified = NOW() WHERE product_id = @m;

-- 6. Штрихкоди відтінків за порталом виробника: Oro Puro 11.1 і 11.7 мали один код, у тонера ARGENTO коду не було
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.ean = '8032947864621' WHERE p.model = 'KERATIN-ORO-PURO-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND d.name = '11.1' AND u.ean = '8032947864638';
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.ean = '8032947864638' WHERE p.model = 'KERATIN-ORO-PURO-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND d.name = '11.7' AND u.ean = '';
UPDATE oc_tiarecolor_unit u JOIN oc_product p ON p.product_id = u.product_id JOIN oc_option_value_description d ON d.option_value_id = u.option_value_id SET u.ean = '8032947860906' WHERE p.model = 'FANOLA-TONER-100-ML' AND d.name = 'ARGENTO' AND u.ean = '';

-- 7. Демо-товари з макета (вигадані ціни й відгуки) приховано: у кожного вже є справжній товар з таблиць
-- «З цим товаром часто купують»: зв'язки з демо переходять на справжні товари
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277765426' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277762449' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277762814' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277765433';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277762449';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277762814';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277170589';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277170619';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML' AND b.model = '8008277170565';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277170589' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277170619' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
INSERT IGNORE INTO oc_product_related (product_id, related_id) SELECT a.product_id, b.product_id FROM oc_product a, oc_product b WHERE a.model = '8008277170565' AND b.model = 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML';
UPDATE oc_product SET status = 0, date_modified = NOW() WHERE status = 1 AND model IN ('FAN-CC-100', 'FAN-COLOR-MASK-PINK', 'FAN-COLOR-MASK-COPPER', 'FAN-WONDER-FREQUENT-350', 'FAN-WONDER-FREQUENT-1000', 'FAN-WONDER-COLOR-LOCKER-350', 'FAN-WONDER-COLOR-LOCKER-1000', 'FAN-WONDER-NO-ORANGE-350', 'FAN-WONDER-NO-ORANGE-1000', 'RR-ARGAN-SHAMPOO-350', 'RR-ARGAN-SHAMPOO-1000', 'FAN-WONDER-NOURISHING-350', 'FAN-WONDER-NOURISHING-1000', 'FAN-ORO-THERAPY-MASK', 'RR-ARGAN-MASK-500', 'RR-ARGAN-MASK-1000', 'FAN-ORO-THERAPY-FLUID', 'RR-ARGAN-OIL', 'FAN-FAN-TOUCH');
-- «Хіти продажу» на головній: ті самі позиції, але справжні товари (якщо список у налаштуваннях теми ще не міняли)
SET @hits = (SELECT CONCAT('[', GROUP_CONCAT(product_id ORDER BY FIELD(model, '8008277170565', 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN', '8008277170619', '8008277170589', '8008277762449', '8008277762708', '8008277762814')), ']') FROM oc_product WHERE model IN ('8008277170565', 'FANOLA-STIIKA-KREM-FARBA-DLIA-VOLOSSIA-100-ML', 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN', '8008277170619', '8008277170589', '8008277762449', '8008277762708', '8008277762814'));
UPDATE oc_setting SET value = JSON_SET(value, '$.hits', JSON_EXTRACT(@hits, '$')) WHERE `key` = 'module_tiarecolor_settings' AND JSON_CONTAINS(value, '[10, 1, 2, 18, 15, 6, 12, 17]', '$.hits');
-- «Новинки» на головній: нові лінійки з фото
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 0 MINUTE), date_modified = NOW() WHERE model = 'COLOR-MASK-MASKA-TONUIUCHA-DLIA-ZHYVLENNIA-TA-ZVOLOZHENN' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 1 MINUTE), date_modified = NOW() WHERE model = '8008277766362' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 2 MINUTE), date_modified = NOW() WHERE model = '8008277766386' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 3 MINUTE), date_modified = NOW() WHERE model = '8008277766348' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 4 MINUTE), date_modified = NOW() WHERE model = '8008277765976' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 5 MINUTE), date_modified = NOW() WHERE model = '8008277765990' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 6 MINUTE), date_modified = NOW() WHERE model = '8008277766027' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 7 MINUTE), date_modified = NOW() WHERE model = '8008277766058' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 8 MINUTE), date_modified = NOW() WHERE model = '8008277762708' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 9 MINUTE), date_modified = NOW() WHERE model = '8008277762449' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 10 MINUTE), date_modified = NOW() WHERE model = '8032947861460' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);
UPDATE oc_product SET date_added = DATE_SUB(NOW(), INTERVAL 11 MINUTE), date_modified = NOW() WHERE model = '8008277762791' AND date_added < DATE_SUB(NOW(), INTERVAL 1 DAY);

-- 8. Товар для перевірки замовлення й оплати (1 грн): решта товарів ще без ціни. Перед запуском сайту — видалити
INSERT INTO oc_product (model, sku, upc, ean, jan, isbn, mpn, location, quantity, stock_status_id, image, manufacturer_id, shipping, price, points, tax_class_id, date_available, weight, weight_class_id, length, width, height, length_class_id, subtract, minimum, sort_order, status, viewed, date_added, date_modified) SELECT 'TC-TEST', '', '', '', '', '', '', '', 1000, 7, '', 0, 1, 1, 0, 0, CURDATE(), 0, 1, 0, 0, 0, 1, 1, 1, 999, 1, 0, DATE_SUB(NOW(), INTERVAL 1 YEAR), NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM oc_product WHERE model = 'TC-TEST');
SET @t = (SELECT product_id FROM oc_product WHERE model = 'TC-TEST' LIMIT 1);
INSERT IGNORE INTO oc_product_to_store (product_id, store_id) VALUES (@t, 0);
INSERT IGNORE INTO oc_product_description (product_id, language_id, name, description, tag, meta_title, meta_description, meta_keyword) SELECT @t, language_id, 'ТЕСТ: перевірка замовлення й оплати, не для продажу', '&lt;p&gt;Службовий товар на 1 грн, щоб перевірити оформлення, оплату та доставку. Перед запуском сайту його буде видалено.&lt;/p&gt;', '', 'ТЕСТ: перевірка замовлення й оплати, не для продажу', '', '' FROM oc_language;
INSERT INTO oc_seo_url (store_id, language_id, query, keyword) SELECT 0, language_id, CONCAT('product_id=', @t), 'test-zamovlennia' FROM oc_language WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM oc_seo_url WHERE keyword = 'test-zamovlennia') t);

-- 9. Лічильники фільтрів порахувати заново
DELETE FROM oc_ocfilter_cache;
TIARECOLOR_SQL
);

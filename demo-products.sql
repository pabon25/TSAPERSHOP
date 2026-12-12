-- Add the local demo catalog after the application has created its SQLite database.
-- Safe to run repeatedly. Product names are prefixed TEST so these records
-- can be found and removed from the admin products page when no longer needed.

BEGIN;

INSERT INTO products(name_en,name_rw,description,description_rw,category_id,price,stock,image)
SELECT
    'TEST - Kigali Linen Shirt',
    'IGERAGEZA - Ishati ya Kigali',
    'A relaxed-fit everyday shirt in breathable linen-look fabric. Warm sand colour, button front, chest pocket and an easy fit for work or weekends.',
    'Ishati yagutse kandi yoroshye kwambara buri munsi, ikozwe mu mwenda uhumeka neza. Ifite ibara ry’umusenyi, utubuto imbere n’umufuka ku gituza.',
    c.id, 24000, 12, 'demo-linen-shirt.svg'
FROM categories c
WHERE c.slug='clothes'
  AND NOT EXISTS (SELECT 1 FROM products WHERE name_en='TEST - Kigali Linen Shirt')
LIMIT 1;

INSERT INTO products(name_en,name_rw,description,description_rw,category_id,price,stock,image)
SELECT
    'TEST - Imigongo Canvas Tote',
    'IGERAGEZA - Isakoshi ya Imigongo',
    'A sturdy reusable canvas tote with a geometric pattern inspired by Imigongo art. Roomy enough for daily essentials, books and market shopping.',
    'Isakoshi ikomeye yongeye gukoreshwa, ifite imirimbo y’ibishushanyo mbonera bya Imigongo. Ifite umwanya uhagije wo gushyiramo ibikoresho bya buri munsi, ibitabo cyangwa ibyo uguze.',
    c.id, 14000, 20, 'demo-canvas-tote.svg'
FROM categories c
WHERE c.slug='clothes'
  AND NOT EXISTS (SELECT 1 FROM products WHERE name_en='TEST - Imigongo Canvas Tote')
LIMIT 1;

INSERT INTO products(name_en,name_rw,description,description_rw,category_id,price,stock,image)
SELECT
    'TEST - Shea Glow Body Lotion',
    'IGERAGEZA - Amavuta ya Shea yo kwisiga',
    'A daily body lotion with a soft shea-inspired scent and a smooth, quick-absorbing texture. A useful sample listing for testing cosmetic details and stock.',
    'Amavuta yo kwisiga ya buri munsi afite impumuro nziza ya shea kandi yinjira mu ruhu vuba. Iki gicuruzwa ni icyo kugerageza ibisobanuro n’umubare w’ibihari.',
    c.id, 9500, 16, 'demo-shea-lotion.svg'
FROM categories c
WHERE c.slug='cosmetics'
  AND NOT EXISTS (SELECT 1 FROM products WHERE name_en='TEST - Shea Glow Body Lotion')
LIMIT 1;

INSERT INTO products(name_en,name_rw,description,description_rw,category_id,price,stock,image)
SELECT
    'TEST - Amaso Hydrating Face Cream',
    'IGERAGEZA - Amavuta atanga ubuhehere mu maso',
    'A lightweight daily face cream sample for checking product pages, price display and ordering. Smooth finish, compact jar and suitable for a simple morning routine.',
    'Amavuta yoroheje yo mu maso yo kugerageza paji y’igicuruzwa, igiciro no gutumiza. Asiga uruhu rworoshye, ari mu gikopo gitoya kandi yakoreshwa mu gitondo.',
    c.id, 12500, 9, 'demo-face-cream.svg'
FROM categories c
WHERE c.slug='cosmetics'
  AND NOT EXISTS (SELECT 1 FROM products WHERE name_en='TEST - Amaso Hydrating Face Cream')
LIMIT 1;

INSERT OR IGNORE INTO product_images(product_id,image,sort_order)
SELECT id,image,0 FROM products
WHERE name_en IN (
    'TEST - Kigali Linen Shirt',
    'TEST - Imigongo Canvas Tote',
    'TEST - Shea Glow Body Lotion',
    'TEST - Amaso Hydrating Face Cream'
);

INSERT OR IGNORE INTO product_images(product_id,image,sort_order)
SELECT p.id, photos.image, photos.sort_order
FROM products p
JOIN (
    SELECT 'TEST - Kigali Linen Shirt' AS name_en, 'demo-linen-shirt-detail.svg' AS image, 1 AS sort_order
    UNION ALL SELECT 'TEST - Kigali Linen Shirt', 'demo-linen-shirt-back.svg', 2
    UNION ALL SELECT 'TEST - Imigongo Canvas Tote', 'demo-canvas-tote-detail.svg', 1
    UNION ALL SELECT 'TEST - Imigongo Canvas Tote', 'demo-canvas-tote-interior.svg', 2
    UNION ALL SELECT 'TEST - Shea Glow Body Lotion', 'demo-shea-lotion-detail.svg', 1
    UNION ALL SELECT 'TEST - Shea Glow Body Lotion', 'demo-shea-lotion-butter.svg', 2
    UNION ALL SELECT 'TEST - Amaso Hydrating Face Cream', 'demo-face-cream-detail.svg', 1
    UNION ALL SELECT 'TEST - Amaso Hydrating Face Cream', 'demo-face-cream-texture.svg', 2
) AS photos ON photos.name_en=p.name_en;

COMMIT;

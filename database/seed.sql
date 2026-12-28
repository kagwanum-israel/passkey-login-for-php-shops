SET NAMES utf8mb4;

INSERT INTO categories (id, name, slug) VALUES
 (1, 'Phones & Tablets', 'phones-tablets'),
 (2, 'Electronics', 'electronics'),
 (3, 'Fashion', 'fashion'),
 (4, 'Home & Kitchen', 'home-kitchen'),
 (5, 'Computing', 'computing'),
 (6, 'Health & Beauty', 'health-beauty'),
 (7, 'Groceries', 'groceries'),
 (8, 'Gaming', 'gaming');

INSERT INTO products (category_id, name, slug, description, price, stock_quantity, is_featured, is_popular) VALUES
 (1, 'Smartphone X5 128GB', 'smartphone-x5-128gb', 'Large 6.5-inch display, 128GB storage, dual camera and all-day battery.', 145000.00, 25, 1, 1),
 (1, 'Budget Smartphone A12 64GB', 'budget-smartphone-a12-64gb', 'Affordable everyday smartphone with 64GB storage and a long-lasting battery.', 68500.00, 40, 0, 1),
 (1, '10-inch Tablet Pro', 'tablet-pro-10-inch', 'Bright 10-inch screen, ideal for study, streaming and video calls.', 119900.00, 15, 1, 0),
 (2, 'Bluetooth Wireless Earbuds', 'bluetooth-wireless-earbuds', 'Compact earbuds with clear sound, charging case and up to 20 hours of playtime.', 12500.00, 80, 1, 1),
 (2, '32-inch HD LED TV', 'led-tv-32-inch', 'Slim HD LED television with HDMI and USB ports.', 98000.00, 12, 1, 0),
 (2, 'Portable Bluetooth Speaker', 'portable-bluetooth-speaker', 'Water-resistant speaker with deep bass and 10 hours of battery life.', 18900.00, 35, 0, 1),
 (3, 'Men''s Classic Sneakers', 'mens-classic-sneakers', 'Comfortable lace-up sneakers with a durable rubber sole.', 15800.00, 60, 1, 1),
 (3, 'Women''s Ankara Print Dress', 'womens-ankara-print-dress', 'Stylish knee-length dress in a bold Ankara print.', 12000.00, 30, 0, 1),
 (3, 'Unisex Backpack 25L', 'unisex-backpack-25l', 'Water-resistant 25-litre backpack with a padded laptop compartment.', 9500.00, 50, 0, 0),
 (4, 'Non-stick Cookware Set 5pcs', 'nonstick-cookware-set-5pcs', 'Five-piece non-stick pot and pan set suitable for gas and electric cookers.', 28500.00, 20, 1, 0),
 (4, 'Electric Kettle 1.8L', 'electric-kettle-1-8l', 'Fast-boil stainless steel kettle with automatic shut-off.', 8900.00, 45, 0, 1),
 (4, 'Rechargeable Standing Fan', 'rechargeable-standing-fan', 'Adjustable standing fan with a built-in battery for power outages.', 32000.00, 18, 1, 0),
 (5, '14-inch Business Laptop 8GB/256GB', 'business-laptop-14-inch', 'Lightweight 14-inch laptop with 8GB RAM and a 256GB SSD.', 385000.00, 10, 1, 0),
 (5, 'Wireless Mouse', 'wireless-mouse', 'Ergonomic 2.4GHz wireless mouse with a USB receiver.', 4500.00, 100, 0, 1),
 (5, '1TB Portable Hard Drive', 'portable-hard-drive-1tb', 'Slim USB 3.0 external hard drive for backups and file transfers.', 42000.00, 28, 0, 0),
 (6, 'Vitamin C Face Serum 30ml', 'vitamin-c-face-serum-30ml', 'Brightening serum for daily skincare routines.', 6500.00, 70, 1, 0),
 (6, 'Electric Hair Clipper', 'electric-hair-clipper', 'Rechargeable clipper with adjustable guards and a cordless option.', 7800.00, 40, 0, 0),
 (7, 'Long Grain Rice 10kg', 'long-grain-rice-10kg', 'Premium long grain rice in a 10kg bag.', 21500.00, 55, 0, 1),
 (7, 'Vegetable Cooking Oil 5L', 'vegetable-cooking-oil-5l', 'Pure refined vegetable oil in a 5-litre container.', 14800.00, 65, 0, 1),
 (8, 'Wireless Game Controller', 'wireless-game-controller', 'Rechargeable wireless controller compatible with PC and Android.', 16500.00, 22, 1, 0);

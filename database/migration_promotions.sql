CREATE TABLE IF NOT EXISTS promotions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    type TEXT NOT NULL, -- 'free_item', 'discount_percent', 'discount_nominal'
    min_spend REAL NOT NULL DEFAULT 0,
    reward_item_id INTEGER, -- used if type is 'free_item'
    reward_value REAL, -- used if type is 'discount_percent' or 'discount_nominal'
    start_date TEXT,
    end_date TEXT,
    is_active INTEGER DEFAULT 1
);

ALTER TABLE sales_transactions ADD COLUMN promo_id INTEGER DEFAULT NULL;
ALTER TABLE services ADD COLUMN promo_id INTEGER DEFAULT NULL;

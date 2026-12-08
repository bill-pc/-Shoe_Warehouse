-- =====================================================================
-- MIGRATION: RÀNG BUỘC KHÓA NGOẠI ON DELETE RESTRICT (KHÔNG CASCADE)
-- Bảo vệ toàn vẹn dữ liệu quan hệ cha - con trên toàn hệ thống
-- =====================================================================

-- 1. categories.supplier_id -> suppliers(supplier_id)
ALTER TABLE public.categories
    DROP CONSTRAINT IF EXISTS categories_supplier_id_fkey;
ALTER TABLE public.categories
    ADD CONSTRAINT categories_supplier_id_fkey
    FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id) ON DELETE RESTRICT;

-- 2. products.category_id -> categories(category_id)
ALTER TABLE public.products
    DROP CONSTRAINT IF EXISTS products_category_id_fkey;
ALTER TABLE public.products
    ADD CONSTRAINT products_category_id_fkey
    FOREIGN KEY (category_id) REFERENCES public.categories(category_id) ON DELETE RESTRICT;

-- 3. product_variants.product_id -> products(product_id)
ALTER TABLE public.product_variants
    DROP CONSTRAINT IF EXISTS product_variants_product_id_fkey;
ALTER TABLE public.product_variants
    ADD CONSTRAINT product_variants_product_id_fkey
    FOREIGN KEY (product_id) REFERENCES public.products(product_id) ON DELETE RESTRICT;

-- 4. transactions.variant_id -> product_variants(variant_id)
ALTER TABLE public.transactions
    DROP CONSTRAINT IF EXISTS transactions_variant_id_fkey;
ALTER TABLE public.transactions
    ADD CONSTRAINT transactions_variant_id_fkey
    FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE RESTRICT;

-- 5. request_details.variant_id -> product_variants(variant_id)
ALTER TABLE public.request_details
    DROP CONSTRAINT IF EXISTS request_details_variant_id_fkey;
ALTER TABLE public.request_details
    ADD CONSTRAINT request_details_variant_id_fkey
    FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE RESTRICT;

-- 6. ticket_details.variant_id -> product_variants(variant_id)
ALTER TABLE public.ticket_details
    DROP CONSTRAINT IF EXISTS ticket_details_variant_id_fkey;
ALTER TABLE public.ticket_details
    ADD CONSTRAINT ticket_details_variant_id_fkey
    FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE RESTRICT;

-- 7. warehouse_record_details.variant_id -> product_variants(variant_id)
ALTER TABLE public.warehouse_record_details
    DROP CONSTRAINT IF EXISTS warehouse_record_details_variant_id_fkey;
ALTER TABLE public.warehouse_record_details
    ADD CONSTRAINT warehouse_record_details_variant_id_fkey
    FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE RESTRICT;

-- 8. purchase_orders.request_id -> requests(request_id)
ALTER TABLE public.purchase_orders
    DROP CONSTRAINT IF EXISTS purchase_orders_request_id_fkey;
ALTER TABLE public.purchase_orders
    ADD CONSTRAINT purchase_orders_request_id_fkey
    FOREIGN KEY (request_id) REFERENCES public.requests(request_id) ON DELETE RESTRICT;

-- 9. tickets.order_id -> purchase_orders(order_id)
ALTER TABLE public.tickets
    DROP CONSTRAINT IF EXISTS tickets_order_id_fkey;
ALTER TABLE public.tickets
    ADD CONSTRAINT tickets_order_id_fkey
    FOREIGN KEY (order_id) REFERENCES public.purchase_orders(order_id) ON DELETE RESTRICT;

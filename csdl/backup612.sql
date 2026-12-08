--
-- PostgreSQL database dump
--

\restrict H7wiXHFdTQrX1XUXbMphSkFj5a4jIyoy0ATnkFsGzOGqifezRIwlcY6SR8ObTiR

-- Dumped from database version 17.9
-- Dumped by pg_dump version 17.9

-- Started on 2026-12-06 01:16:05

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- TOC entry 26 (class 2615 OID 50843)
-- Name: public; Type: SCHEMA; Schema: -; Owner: postgres
--

-- *not* creating schema, since initdb creates it


ALTER SCHEMA public OWNER TO postgres;

--
-- TOC entry 5470 (class 0 OID 0)
-- Dependencies: 26
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: postgres
--

COMMENT ON SCHEMA public IS '';


--
-- TOC entry 2 (class 3079 OID 50844)
-- Name: vector; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS vector WITH SCHEMA public;


--
-- TOC entry 5472 (class 0 OID 0)
-- Dependencies: 2
-- Name: EXTENSION vector; Type: COMMENT; Schema: -; Owner: 
--

COMMENT ON EXTENSION vector IS 'vector data type and ivfflat and hnsw access methods';


--
-- TOC entry 295 (class 1255 OID 51172)
-- Name: fn_clean_variant_from_shelves(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.fn_clean_variant_from_shelves() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE
    r RECORD;
    v_tier_key TEXT;
    v_slot_key TEXT;
    v_new_layout JSONB;
    v_modified BOOLEAN;
    v_new_array JSONB;
    v_target_id INT;
BEGIN
    -- Xác định variant_id cần loại bỏ khỏi kệ hàng
    IF TG_OP = 'DELETE' THEN
        v_target_id := OLD.variant_id;
    ELSIF TG_OP = 'UPDATE' THEN
        -- Chỉ kích hoạt khi trạng thái is_deleted chuyển từ false -> true (Xóa mềm)
        IF OLD.is_deleted = false AND NEW.is_deleted = true THEN
            v_target_id := NEW.variant_id;
        ELSE
            -- Không phải hành động xóa mềm -> Bỏ qua không xử lý
            RETURN NEW;
        END IF;
    END IF;

    -- Lặp qua từng kệ hàng trong kho
    FOR r IN SELECT shelf_id, layout FROM public.shelves LOOP
        v_new_layout := r.layout;
        v_modified := FALSE;

        -- Duyệt qua từng tầng (tier) của kệ
        FOR v_tier_key IN SELECT jsonb_object_keys(r.layout) LOOP
            -- Duyệt qua từng ô chứa giày (slot) trong tầng
            FOR v_slot_key IN SELECT jsonb_object_keys(r.layout -> v_tier_key) LOOP
                
                -- Trích xuất mảng JSONB dưới dạng TEXT (loại bỏ dấu ngoặc kép của String nếu có)
                -- Lọc bỏ phần tử trùng với v_target_id và gom lại thành mảng JSONB mới
                SELECT jsonb_agg(elem::int) INTO v_new_array
                FROM jsonb_array_elements_text(r.layout -> v_tier_key -> v_slot_key) AS elem
                WHERE elem::int != v_target_id;

                -- Nếu mảng mới trống (tất cả giày bị lọc bỏ hoặc mảng ban đầu rỗng)
                IF v_new_array IS NULL THEN
                    v_new_array := '[]'::jsonb;
                END IF;

                -- So sánh độ dài: Nếu có sự thay đổi về số lượng giày trong ô
                IF jsonb_array_length(r.layout -> v_tier_key -> v_slot_key) != jsonb_array_length(v_new_array) THEN
                    v_new_layout := jsonb_set(v_new_layout, ARRAY[v_tier_key, v_slot_key], v_new_array);
                    v_modified := TRUE;
                END IF;
            END LOOP;
        END LOOP;

        -- Nếu layout của kệ này có sự thay đổi -> Tiến hành cập nhật Database
        IF v_modified THEN
            UPDATE public.shelves 
            SET layout = v_new_layout 
            WHERE shelf_id = r.shelf_id;
        END IF;
    END LOOP;

    -- Trả về kết quả để hoàn tất giao dịch
    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    ELSE
        RETURN NEW;
    END IF;
END;
$$;


ALTER FUNCTION public.fn_clean_variant_from_shelves() OWNER TO postgres;

--
-- TOC entry 289 (class 1255 OID 51173)
-- Name: fn_log_system_changes(); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.fn_log_system_changes() RETURNS trigger
    LANGUAGE plpgsql
    AS $_$
DECLARE
    v_user_id INT;
    v_pk_col TEXT;
    v_target_id INT;
BEGIN
    -- Lấy ID user từ session PHP truyền xuống (an toàn)
    BEGIN
        v_user_id := COALESCE(current_setting('audit.user_id', true), '0')::INT;
    EXCEPTION WHEN OTHERS THEN
        v_user_id := 0;
    END;

    -- Lấy tên cột khóa chính
    v_pk_col := public.get_primary_key_column(TG_TABLE_NAME::TEXT);

    -- Chỉ thực hiện nếu bảng có khóa chính
    IF v_pk_col IS NOT NULL THEN
        BEGIN
            IF (TG_OP = 'INSERT') THEN
                EXECUTE format('SELECT ($1).%I::text::int', v_pk_col) USING NEW INTO v_target_id;
                INSERT INTO public.system_audit_logs (user_id, action_type, table_name, target_id, new_data)
                VALUES (v_user_id, 'INSERT', TG_TABLE_NAME, v_target_id, row_to_json(NEW));
                
            ELSIF (TG_OP = 'UPDATE') THEN
                EXECUTE format('SELECT ($1).%I::text::int', v_pk_col) USING NEW INTO v_target_id;
                INSERT INTO public.system_audit_logs (user_id, action_type, table_name, target_id, old_data, new_data)
                VALUES (v_user_id, 'UPDATE', TG_TABLE_NAME, v_target_id, row_to_json(OLD), row_to_json(NEW));
                
            ELSIF (TG_OP = 'DELETE') THEN
                EXECUTE format('SELECT ($1).%I::text::int', v_pk_col) USING OLD INTO v_target_id;
                INSERT INTO public.system_audit_logs (user_id, action_type, table_name, target_id, old_data)
                VALUES (v_user_id, 'DELETE', TG_TABLE_NAME, v_target_id, row_to_json(OLD));
            END IF;
        EXCEPTION WHEN OTHERS THEN
            -- Lỗi ghi log sẽ không chặn lệnh chính (Update/Delete) của bồ
            RAISE NOTICE 'Audit Log Error: %', SQLERRM;
        END;
    END IF;

    -- Trả về giá trị phù hợp để lệnh chính tiếp tục
    IF (TG_OP = 'DELETE') THEN RETURN OLD; ELSE RETURN NEW; END IF;
END;
$_$;


ALTER FUNCTION public.fn_log_system_changes() OWNER TO postgres;

--
-- TOC entry 291 (class 1255 OID 51174)
-- Name: get_primary_key_column(text); Type: FUNCTION; Schema: public; Owner: postgres
--

CREATE FUNCTION public.get_primary_key_column(p_table_name text) RETURNS text
    LANGUAGE plpgsql
    AS $$
DECLARE
    pk_column TEXT;
BEGIN
    SELECT a.attname INTO pk_column
    FROM   pg_index i
    JOIN   pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)
    WHERE  i.indrelid = p_table_name::regclass AND i.indisprimary;
    RETURN pk_column;
EXCEPTION WHEN OTHERS THEN
    RETURN NULL;
END;
$$;


ALTER FUNCTION public.get_primary_key_column(p_table_name text) OWNER TO postgres;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 241 (class 1259 OID 51177)
-- Name: categories; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.categories (
    category_id integer NOT NULL,
    category_name character varying(100) NOT NULL,
    description text,
    created_by integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    is_deleted boolean DEFAULT false,
    logo character varying(255) DEFAULT NULL::character varying,
    status boolean DEFAULT true,
    supplier_id integer
);


ALTER TABLE public.categories OWNER TO postgres;

--
-- TOC entry 240 (class 1259 OID 51176)
-- Name: categories_category_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.categories_category_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.categories_category_id_seq OWNER TO postgres;

--
-- TOC entry 270 (class 1259 OID 59889)
-- Name: categories_category_id_seq1; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.categories ALTER COLUMN category_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.categories_category_id_seq1
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 265 (class 1259 OID 59736)
-- Name: documents; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.documents (
    document_id integer NOT NULL,
    ticket_id integer NOT NULL,
    document_type character varying(50) NOT NULL,
    document_code character varying(100),
    file_name character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    uploaded_by integer,
    uploaded_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    note text,
    CONSTRAINT documents_type_check CHECK (((document_type)::text = ANY ((ARRAY['HOA_DON_NHAP_HANG'::character varying, 'CHUNG_TU_THANH_TOAN'::character varying, 'BIEN_BAN_NHAN_HANG'::character varying, 'KHAC'::character varying])::text[])))
);


ALTER TABLE public.documents OWNER TO postgres;

--
-- TOC entry 264 (class 1259 OID 59735)
-- Name: documents_document_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.documents ALTER COLUMN document_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.documents_document_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 242 (class 1259 OID 51189)
-- Name: product_variants; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.product_variants (
    variant_id integer NOT NULL,
    product_id integer NOT NULL,
    size character varying(10) NOT NULL,
    color character varying(50) NOT NULL,
    is_deleted boolean DEFAULT false,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    stock integer DEFAULT 0,
    status boolean DEFAULT true,
    sku character varying(50),
    reserved_stock integer DEFAULT 0,
    import_price numeric(15,2) DEFAULT 0 NOT NULL,
    CONSTRAINT product_variants_import_price_check CHECK ((import_price >= (0)::numeric))
);


ALTER TABLE public.product_variants OWNER TO postgres;

--
-- TOC entry 243 (class 1259 OID 51197)
-- Name: product_variants_variant_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.product_variants_variant_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.product_variants_variant_id_seq OWNER TO postgres;

--
-- TOC entry 244 (class 1259 OID 51198)
-- Name: product_variants_variant_id_seq1; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.product_variants ALTER COLUMN variant_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.product_variants_variant_id_seq1
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 245 (class 1259 OID 51199)
-- Name: products; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.products (
    product_id integer NOT NULL,
    product_name character varying(150) NOT NULL,
    category_id integer NOT NULL,
    is_deleted boolean DEFAULT false,
    created_by integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    product_image character varying(255),
    status boolean DEFAULT true,
    image_embedding public.vector(512)
);


ALTER TABLE public.products OWNER TO postgres;

--
-- TOC entry 246 (class 1259 OID 51207)
-- Name: products_product_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.products_product_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.products_product_id_seq OWNER TO postgres;

--
-- TOC entry 247 (class 1259 OID 51208)
-- Name: products_product_id_seq1; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.products ALTER COLUMN product_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.products_product_id_seq1
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 272 (class 1259 OID 60219)
-- Name: purchase_orders; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.purchase_orders (
    order_id integer NOT NULL,
    order_code character varying(50) NOT NULL,
    supplier_id integer,
    supplier_name character varying(255),
    supplier_address text,
    total_amount numeric(15,2) DEFAULT 0 NOT NULL,
    status character varying(50) DEFAULT 'Đã khởi tạo'::character varying NOT NULL,
    created_by integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    note text,
    request_id integer,
    staff_id integer
);


ALTER TABLE public.purchase_orders OWNER TO postgres;

--
-- TOC entry 271 (class 1259 OID 60218)
-- Name: purchase_orders_order_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.purchase_orders ALTER COLUMN order_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.purchase_orders_order_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 267 (class 1259 OID 59838)
-- Name: reconciliation_records; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.reconciliation_records (
    reconciliation_id integer NOT NULL,
    ticket_id integer NOT NULL,
    reconciled_by integer,
    result character varying(50) NOT NULL,
    reconciled_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    note text,
    reconciliation_code character varying(50),
    CONSTRAINT reconciliation_result_check CHECK (((result)::text = ANY ((ARRAY['Khớp dữ liệu'::character varying, 'Không khớp dữ liệu'::character varying])::text[])))
);


ALTER TABLE public.reconciliation_records OWNER TO postgres;

--
-- TOC entry 266 (class 1259 OID 59837)
-- Name: reconciliation_records_reconciliation_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.reconciliation_records ALTER COLUMN reconciliation_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.reconciliation_records_reconciliation_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 276 (class 1259 OID 60575)
-- Name: request_details; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.request_details (
    detail_id integer NOT NULL,
    request_id integer NOT NULL,
    variant_id integer NOT NULL,
    quantity integer NOT NULL,
    unit_price numeric(14,2) DEFAULT 0 NOT NULL,
    supplier_id integer,
    CONSTRAINT request_details_quantity_check CHECK ((quantity > 0))
);


ALTER TABLE public.request_details OWNER TO postgres;

--
-- TOC entry 275 (class 1259 OID 60574)
-- Name: request_details_detail_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.request_details ALTER COLUMN detail_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.request_details_detail_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 274 (class 1259 OID 60545)
-- Name: requests; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.requests (
    request_id integer NOT NULL,
    request_code character varying(50) NOT NULL,
    request_type character varying(20) DEFAULT 'IMPORT'::character varying NOT NULL,
    supplier_id integer,
    supplier_name character varying(255),
    manager_id integer,
    approved_id integer,
    approved_at timestamp without time zone,
    status character varying(50) DEFAULT 'Chờ duyệt'::character varying NOT NULL,
    note text,
    is_deleted boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    buyer_unit character varying(255) DEFAULT 'Cửa hàng Giày'::character varying,
    buyer_address text DEFAULT '12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM'::text,
    export_type character varying(150) DEFAULT 'Xuất kho kiêm vận chuyển nội bộ'::character varying,
    receiver_address text,
    CONSTRAINT requests_request_type_check CHECK (((request_type)::text = ANY ((ARRAY['IMPORT'::character varying, 'EXPORT'::character varying])::text[])))
);


ALTER TABLE public.requests OWNER TO postgres;

--
-- TOC entry 273 (class 1259 OID 60544)
-- Name: requests_request_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.requests ALTER COLUMN request_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.requests_request_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 248 (class 1259 OID 51209)
-- Name: shelves; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.shelves (
    shelf_id integer NOT NULL,
    shelf_name character varying(50) NOT NULL,
    total_tiers integer DEFAULT 4,
    slots_per_tier integer DEFAULT 6,
    max_capacity_per_slot integer DEFAULT 4,
    layout jsonb DEFAULT '{}'::jsonb NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    is_deleted boolean DEFAULT true,
    status boolean DEFAULT true
);


ALTER TABLE public.shelves OWNER TO postgres;

--
-- TOC entry 249 (class 1259 OID 51222)
-- Name: shelves_shelf_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.shelves ALTER COLUMN shelf_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.shelves_shelf_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 250 (class 1259 OID 51223)
-- Name: shelves_shelf_id_seq1; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.shelves_shelf_id_seq1
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.shelves_shelf_id_seq1 OWNER TO postgres;

--
-- TOC entry 269 (class 1259 OID 59870)
-- Name: suppliers; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.suppliers (
    supplier_id integer NOT NULL,
    supplier_name character varying(255) NOT NULL,
    address text,
    is_deleted boolean DEFAULT false,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    phone character varying(30),
    status boolean DEFAULT true NOT NULL
);


ALTER TABLE public.suppliers OWNER TO postgres;

--
-- TOC entry 268 (class 1259 OID 59869)
-- Name: suppliers_supplier_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.suppliers ALTER COLUMN supplier_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.suppliers_supplier_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 251 (class 1259 OID 51224)
-- Name: system_audit_logs; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.system_audit_logs (
    audit_id integer NOT NULL,
    user_id integer,
    action_type character varying(20),
    table_name character varying(50),
    target_id integer,
    old_data jsonb,
    new_data jsonb,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


ALTER TABLE public.system_audit_logs OWNER TO postgres;

--
-- TOC entry 252 (class 1259 OID 51230)
-- Name: system_audit_logs_audit_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.system_audit_logs ALTER COLUMN audit_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.system_audit_logs_audit_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 253 (class 1259 OID 51232)
-- Name: ticket_details; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ticket_details (
    detail_id integer NOT NULL,
    ticket_id integer NOT NULL,
    variant_id integer NOT NULL,
    quantity integer NOT NULL,
    processed_qty integer DEFAULT 0,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    qr_code text,
    note text,
    is_diff boolean DEFAULT false,
    CONSTRAINT ticket_details_quantity_check CHECK ((quantity > 0))
);


ALTER TABLE public.ticket_details OWNER TO postgres;

--
-- TOC entry 254 (class 1259 OID 51241)
-- Name: ticket_details_detail_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ticket_details ALTER COLUMN detail_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.ticket_details_detail_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 255 (class 1259 OID 51242)
-- Name: ticket_import_temp; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.ticket_import_temp (
    temp_id integer NOT NULL,
    ticket_id integer NOT NULL,
    variant_id integer NOT NULL,
    expected_qty integer NOT NULL,
    actual_qty integer DEFAULT 0,
    scanned_image text,
    status character varying(50) DEFAULT 'PENDING'::character varying,
    discrepancy_type character varying(20) DEFAULT 'MATCH'::character varying,
    note text,
    staff_id integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    putaway_locations jsonb,
    is_diff boolean DEFAULT false,
    qr_code text
);


ALTER TABLE public.ticket_import_temp OWNER TO postgres;

--
-- TOC entry 256 (class 1259 OID 51252)
-- Name: ticket_import_temp_temp_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.ticket_import_temp ALTER COLUMN temp_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.ticket_import_temp_temp_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 257 (class 1259 OID 51253)
-- Name: tickets; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.tickets (
    ticket_id integer NOT NULL,
    ticket_code character varying(50),
    ticket_type character varying(20) NOT NULL,
    status character varying(50) DEFAULT 'Chờ xử lý'::character varying,
    manager_id integer NOT NULL,
    staff_id integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    batch_code character varying(100),
    completed_at timestamp without time zone,
    is_deleted boolean DEFAULT false,
    is_diff boolean DEFAULT false,
    supplier_name character varying(255),
    parent_ticket_id integer,
    note text,
    supplier_id integer,
    accountant_id integer,
    order_id integer,
    request_id integer,
    CONSTRAINT tickets_status_check CHECK (((status)::text = ANY ((ARRAY['Chờ xử lý'::character varying, 'Chờ nhập hàng'::character varying, 'Đang xử lý'::character varying, 'Tạm ngừng'::character varying, 'Chờ lập biên bản'::character varying, 'Đã nhập'::character varying, 'Có sai lệch'::character varying, 'Đã hoàn thành'::character varying])::text[]))),
    CONSTRAINT tickets_ticket_type_check CHECK (((ticket_type)::text = ANY (ARRAY[('IMPORT'::character varying)::text, ('EXPORT'::character varying)::text])))
);


ALTER TABLE public.tickets OWNER TO postgres;

--
-- TOC entry 258 (class 1259 OID 51262)
-- Name: tickets_ticket_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.tickets ALTER COLUMN ticket_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.tickets_ticket_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 259 (class 1259 OID 51263)
-- Name: transactions; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.transactions (
    transaction_id integer NOT NULL,
    transaction_type character varying(20) NOT NULL,
    variant_id integer NOT NULL,
    quantity integer NOT NULL,
    user_id integer,
    reference_id character varying(50),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT transactions_quantity_check CHECK ((quantity > 0)),
    CONSTRAINT transactions_transaction_type_check CHECK (((transaction_type)::text = ANY (ARRAY[('IMPORT'::character varying)::text, ('EXPORT'::character varying)::text])))
);


ALTER TABLE public.transactions OWNER TO postgres;

--
-- TOC entry 260 (class 1259 OID 51269)
-- Name: transactions_transaction_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.transactions_transaction_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.transactions_transaction_id_seq OWNER TO postgres;

--
-- TOC entry 261 (class 1259 OID 51270)
-- Name: transactions_transaction_id_seq1; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.transactions ALTER COLUMN transaction_id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.transactions_transaction_id_seq1
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 262 (class 1259 OID 51271)
-- Name: users; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.users (
    user_id integer NOT NULL,
    password_hash character varying(255) NOT NULL,
    full_name character varying(100),
    role character varying(20) NOT NULL,
    status boolean DEFAULT true,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    is_deleted boolean DEFAULT false,
    phone_number character varying(20),
    address text,
    CONSTRAINT users_role_check CHECK (((role)::text = ANY ((ARRAY['ADMIN'::character varying, 'OWNER'::character varying, 'ACCOUNTANT'::character varying, 'MANAGER'::character varying, 'STAFF'::character varying])::text[])))
);


ALTER TABLE public.users OWNER TO postgres;

--
-- TOC entry 263 (class 1259 OID 51280)
-- Name: users_user_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.users_user_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.users_user_id_seq OWNER TO postgres;

--
-- TOC entry 280 (class 1259 OID 60765)
-- Name: warehouse_record_details; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.warehouse_record_details (
    record_detail_id integer NOT NULL,
    record_id integer NOT NULL,
    variant_id integer NOT NULL,
    expected_qty integer DEFAULT 0 NOT NULL,
    actual_qty integer DEFAULT 0 NOT NULL,
    note text,
    CONSTRAINT warehouse_record_details_actual_qty_check CHECK ((actual_qty >= 0)),
    CONSTRAINT warehouse_record_details_expected_qty_check CHECK ((expected_qty >= 0))
);


ALTER TABLE public.warehouse_record_details OWNER TO postgres;

--
-- TOC entry 279 (class 1259 OID 60764)
-- Name: warehouse_record_details_record_detail_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.warehouse_record_details ALTER COLUMN record_detail_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.warehouse_record_details_record_detail_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 278 (class 1259 OID 60741)
-- Name: warehouse_records; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.warehouse_records (
    record_id integer NOT NULL,
    record_code character varying(50) NOT NULL,
    record_type character varying(20) DEFAULT 'IMPORT'::character varying NOT NULL,
    ticket_id integer NOT NULL,
    staff_id integer,
    status character varying(50) DEFAULT 'Đã nhập'::character varying NOT NULL,
    confirmed_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    note text,
    CONSTRAINT warehouse_records_record_type_check CHECK (((record_type)::text = ANY ((ARRAY['IMPORT'::character varying, 'EXPORT'::character varying])::text[])))
);


ALTER TABLE public.warehouse_records OWNER TO postgres;

--
-- TOC entry 277 (class 1259 OID 60740)
-- Name: warehouse_records_record_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

ALTER TABLE public.warehouse_records ALTER COLUMN record_id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.warehouse_records_record_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- TOC entry 5425 (class 0 OID 51177)
-- Dependencies: 241
-- Data for Name: categories; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.categories (category_id, category_name, description, created_by, created_at, is_deleted, logo, status, supplier_id) FROM stdin;
1	NIKE	\N	118999	2026-12-05 18:06:18.316245	f	nike_1796468778.jpg	t	1
3	ADIDAS	\N	118999	2026-12-05 18:06:54.526297	f	adidas_1796468814.jpg	t	2
2	VANS	\N	118999	2026-12-05 18:06:41.569769	f	vans_1796469331.jpg	t	1
\.


--
-- TOC entry 5449 (class 0 OID 59736)
-- Dependencies: 265
-- Data for Name: documents; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.documents (document_id, ticket_id, document_type, document_code, file_name, file_path, uploaded_by, uploaded_at, note) FROM stdin;
1	1	HOA_DON_NHAP_HANG	HDM-261205-0001	asia.jpg	uploads/documents/HDM_20261205_201605_bfae453e.jpg	947594	2026-12-05 20:16:05.626919	
\.


--
-- TOC entry 5426 (class 0 OID 51189)
-- Dependencies: 242
-- Data for Name: product_variants; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.product_variants (variant_id, product_id, size, color, is_deleted, created_at, stock, status, sku, reserved_stock, import_price) FROM stdin;
1	2	40	WHITE	f	2026-12-05 18:16:02.477307	0	t	NI-NBPL-WHI-40	0	120000.00
3	3	40	BLACK	f	2026-12-05 18:16:18.803305	20	t	VA-VOSC-BLA-40	0	99000.00
2	1	41	WHITE	f	2026-12-05 18:16:10.380745	5	t	NI-NAF1-WHI-41	0	110000.00
\.


--
-- TOC entry 5429 (class 0 OID 51199)
-- Dependencies: 245
-- Data for Name: products; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.products (product_id, product_name, category_id, is_deleted, created_by, created_at, product_image, status, image_embedding) FROM stdin;
1	Nike Air Force 1	1	f	118999	2026-12-05 18:14:31.045862	1796469271_master_6b13f2170b37e.jpg	t	[-0.32350117,0.15551573,-0.16278401,0.20277801,-0.1203551,-0.076072045,0.17781958,-0.3488571,0.0015504491,-0.45143694,-0.2506093,-0.4837121,0.0796521,0.4990356,-0.10509989,0.014563292,-0.35451818,0.36795703,-0.18747227,-0.43074548,0.24799651,0.29010066,-0.4910961,0.11014768,-0.34142146,-0.21004702,-0.5804106,-0.017754566,-0.43252712,-0.29496282,-0.4069665,-0.3440134,0.11898148,0.3731999,-0.26578474,-0.26250678,-0.3269424,-0.14772055,0.1848591,2.3248959,0.018400589,-0.17786676,0.052811947,0.31991786,-0.3838769,-0.052694395,0.17400111,-0.15479219,0.24888375,0.37211162,0.54776794,0.46329156,0.56138885,-0.25608793,-0.31473053,0.12942731,0.3206277,0.14854705,-0.1526601,0.12894315,0.23771787,-0.1651457,0.11538239,-0.56694007,-0.061903663,0.88145345,0.20003238,-0.01316601,0.23197336,-0.18508479,-0.058840327,0.62236744,0.2965914,0.48359752,-0.97885823,-0.42864522,0.5918609,0.062088363,-0.06944688,-0.49889985,-0.5267043,2.2160084,-0.1954597,0.166803,-0.20590231,0.14685383,-0.8740569,-0.1047474,-0.17605272,-0.16405797,-0.6093833,0.050128497,0.47287163,-0.3975576,0.04625014,-0.36917913,-0.15712625,-0.35356444,-0.32026637,0.556538,-0.7523316,-0.3498188,-0.19687673,0.12692145,0.09487145,-0.97005236,0.58568287,-0.36745027,0.3001136,0.43448028,-0.21501541,0.08736275,0.48558268,0.098863095,-0.04077316,-0.06467432,-0.31778038,-0.46217152,-0.66322744,0.44964698,-0.118466586,0.12769307,0.043381,0.12506306,0.061316866,-0.25239223,-0.5212083,-0.53247434,0.022820612,-0.15625194,-0.15954278,0.091187075,-0.49078622,-0.35165223,0.23174244,0.4556932,-0.10573259,0.27583542,0.03928647,0.2917175,-0.1951903,0.050692968,0.114954665,-0.3878468,-0.28851795,-0.1017166,0.44015843,-0.3614308,0.17383221,0.0073820353,0.40501922,-0.3555317,-0.016836967,-0.28937662,0.345025,0.10962593,-0.37044665,0.061871916,-0.121079616,-0.39163876,-0.90410274,0.17468172,-0.40986863,-0.00536263,0.45735016,0.5579566,-0.06527187,0.3502028,-0.36734644,-0.086446196,-0.03733299,-0.22187681,-0.1399186,0.7290305,0.14298844,0.14193992,-0.48600954,0.1942063,-0.31176203,0.22644019,-0.11155344,-0.058858544,0.06592816,0.42432737,-0.07455959,-0.4019248,0.03544183,0.14911208,0.1593241,0.45951432,-0.18404895,-0.109806806,0.4167057,0.23998725,0.14507656,0.08968194,0.32152858,-0.3535468,0.37232912,0.9657664,-0.5130298,-0.55544376,-0.124291085,0.03655617,0.23710449,-0.13310981,0.22233568,-0.30628,0.041789852,0.3286151,0.01967023,0.13340633,-0.08357802,-0.0021184273,-0.4055934,0.3580696,-0.41853884,-0.10340988,0.2832491,0.072105534,0.015366511,-0.22582138,0.43180954,-0.19070102,-0.05009254,-0.15935318,-0.3552734,0.051236913,0.20149136,0.05677026,-0.20537339,-0.13954212,0.13690948,-0.21720478,-0.70500135,0.3669036,0.24114683,0.31976178,-0.44064745,-0.2762873,0.5184436,-0.2020465,0.08937754,0.0003176611,0.016242687,0.093152896,0.33441353,-0.3356728,0.102986984,-0.1781222,-0.6580961,-0.9940793,1.022505,0.31374633,-0.50435364,0.083890185,-0.59464645,-0.24413365,-0.017137371,0.15104496,0.1956208,-0.016212652,-0.0028156769,0.043698397,-0.2611013,0.096549585,-0.17726378,-0.18238397,0.19203782,0.020614835,0.566312,0.3342003,-0.5644245,-0.26820365,-0.042189386,-0.6625428,0.252754,0.45339802,0.6296297,-0.17162386,-0.82237285,-0.19335485,-0.3070656,-0.4102481,-0.21659032,0.042015623,-0.18690997,-0.09051861,-0.279347,0.35815644,0.4338004,-0.35489428,-0.40654036,0.07840352,0.41178134,0.06146303,0.15629718,0.88426965,0.24283019,-0.038359083,-0.41379175,0.50592655,0.5040519,-0.2156176,0.45749435,-0.314028,0.13014232,-0.19613722,0.03982111,0.08972822,-0.24155134,-0.21382792,-0.72064924,0.03425574,-0.33697718,-0.009254068,-0.08264734,0.02061225,0.06808958,0.33322144,-0.02371384,0.6588063,0.0007353425,-0.056379117,-0.2058483,-0.14974588,-0.44699606,-0.2894416,-0.26975915,0.2357794,-0.022777034,0.28169325,-0.34090778,0.24757326,-0.018143917,0.004401434,0.09002735,0.31596142,0.62186736,0.2023515,0.00488146,-0.61622816,0.5361115,0.5202307,0.39344183,0.13078497,0.41870302,0.011188179,0.0023541823,-0.46868154,0.85261476,-0.27179036,-0.102416515,-0.7141329,-0.27315006,0.48809004,-0.2655706,0.0507304,0.2563064,-0.12261613,-0.35604915,-0.16317391,1.0096222,0.304681,-0.22020082,-0.31581753,-0.07009562,-0.3748408,0.0850334,0.6508953,-0.09369403,-0.08001598,0.12736347,-0.32591233,0.494378,-0.34239748,0.55485916,0.25762522,0.009034229,-0.26089883,0.27626133,-0.043330297,1.4654615,-0.3558276,0.15626751,-0.6351107,0.092395335,-0.21070755,0.09622061,-0.1469824,-0.5434681,-0.45587197,0.13815516,-0.17030774,0.22979319,0.5293136,0.092946425,-0.31161675,-0.48704648,0.38804498,0.03798885,0.16587526,-0.029157674,-0.0930168,-0.1308341,-0.28635147,0.5437018,0.13574259,-0.19786774,-0.11931022,-0.4916809,0.07603172,-0.35589153,-0.4268509,0.59199136,-0.46699056,-0.31955963,-0.4532469,-0.2892213,0.66563386,-0.21234761,-0.10678602,0.22100666,0.41989532,-0.18527845,-0.21568504,0.07583609,0.32768685,-0.047668613,0.009057984,0.06991862,-0.18042774,-0.45101726,0.33852276,0.17053446,-0.3020278,-0.14783084,-0.03970071,0.30103666,-0.20914185,0.022762991,0.10065334,5.7437453,-0.21550226,-0.45955855,0.54552287,-0.2967361,0.20350212,-0.005374722,-0.4419684,-0.2804608,-0.6944805,0.13305439,0.04756913,0.3277376,0.24317478,-0.29977039,-0.29237524,-0.61200935,-0.42103323,-0.004723617,-0.4770537,-0.45802402,-0.41668543,0.28220046,-0.47168145,0.1552864,0.3159938,0.1755143,-0.29473013,-0.059435107,0.08446428,0.42754486,-0.1111176,-0.042119466,-0.78528374,0.32646036,-0.34925243,0.09137547,0.29461467,-0.079355635,-0.12800059,0.052506626,0.023542594,-0.18624786,-0.0077968165,0.09064689,-0.279839,0.04644846,0.17657354,0.06691005,-0.09030567,0.06639358,-0.21964765,-0.6693223,0.39186373,0.12601918,0.23487613,0.09589698,-0.3246973,0.29166815,0.30280355,0.6010594,-0.46762586,0.35575625,0.5438373,0.1625107,1.2073822,0.18518424,0.10056936,0.20992541,0.53317815]
2	Nike Blazer Phantom Low	1	f	118999	2026-12-05 18:14:46.626129	1796469286_master_6b13f22698dfd.jpg	t	[-0.03054114,-0.22781986,0.14519154,0.44294384,-0.14434762,0.13010882,0.14574006,-0.1564379,0.28706014,-0.32669088,-0.43667957,-0.1614964,0.34614277,0.11550732,0.048940934,0.14300364,-0.061762966,0.19286829,0.23822565,-0.10730755,0.35143423,0.25855833,-0.1753179,0.09812698,-0.1780416,-0.0029024421,-0.491108,0.18404016,-0.34529376,-0.43511286,-0.44693798,0.007758569,-0.08358883,0.23537984,-0.59067816,-0.3217868,-0.33409342,-0.18549366,-0.015977763,2.2381203,0.28741425,-0.11608831,-0.17127095,0.042850547,-0.55735826,-0.09791587,0.025911968,-0.35194707,0.33558303,0.011971064,-0.096062094,0.20174894,0.35479793,-0.30249074,-0.11783546,0.27710682,0.36032173,0.19629799,-0.2952506,-0.023035565,0.5803843,-0.37538728,0.43336052,-0.4602979,-0.22714178,0.87194264,0.19677667,-0.017993396,-0.044129267,-0.19506305,-0.024882171,0.7334442,0.05001144,0.52461874,-0.9150344,-0.24550352,0.8072559,-0.011641661,-0.10429603,-0.14186773,-0.5237249,2.1070719,-0.3551727,0.063090004,0.23726043,-0.1447265,-0.76385874,-0.14348105,-0.25476798,-0.33617532,-0.20056124,0.15036626,0.44929576,-0.3491019,0.12994274,-0.35237873,-0.007475119,-0.23307742,-0.47293922,0.39185423,-0.46214148,-0.12958215,-0.10771048,0.4379929,0.42923594,-0.7482703,0.7611978,-0.46006408,0.0017088577,0.4952522,-0.24024045,0.118796475,0.37401858,-0.2890172,-0.05576135,-0.04051808,-0.623118,-0.16136798,-0.46306434,0.22043628,0.24884164,-0.16506751,0.06718671,0.58133256,0.15277167,0.13008508,-0.5533241,-0.8020611,0.3162875,-0.24083722,-0.040539738,0.20968784,-0.5384298,-0.15474415,0.07030555,0.09530589,-0.068892874,0.39180097,-0.20050567,-0.024477126,-0.24904217,-0.015292719,0.031074027,-0.22819255,-0.7917586,-0.16196898,0.43721294,-0.19102451,0.0407242,0.23419943,0.31114787,-0.14868785,-0.034688227,-0.46831626,0.6570977,0.08132825,-0.3724689,0.0242197,-0.148068,-0.60955626,-0.6062816,0.21927637,-0.10548049,-0.05597416,0.50200534,0.5620136,0.2374809,0.24424721,-0.10583207,0.10244578,-0.2479259,-0.104991585,-0.06425713,0.6247585,0.6478362,-0.10291611,-0.70746166,0.00538736,-0.6983251,0.18381926,-0.18197206,-0.15412243,0.097714216,0.35023612,-0.22560047,-0.38145402,0.008629599,0.12726136,0.33425257,0.456057,-0.06358427,0.15603542,0.52754897,0.04707938,0.55467546,-0.18241741,0.16703607,-0.3106791,-0.02423383,0.80694765,-0.47606915,-0.13621578,-0.19975284,0.1130834,0.18373819,-0.17942542,0.20874453,-0.5585922,0.097590506,0.3829639,0.4341691,0.19050555,0.21081485,0.14419805,-0.47326395,0.25279018,-0.06399102,-0.19229871,0.3507918,0.14999112,-0.13108535,-0.19791739,0.21033488,0.09282515,-0.15188667,-0.19334242,-0.16768292,0.16131824,0.11576535,-0.14615048,-0.011263099,-0.1413103,0.03269971,-0.19534336,-0.5086829,0.14373037,0.35642648,0.5903655,-0.5115652,-0.08746479,0.6363525,-0.16403362,0.077555284,0.09650025,-0.5019312,0.06252347,0.06330916,-0.5348588,0.19099517,-0.04746445,-0.4025642,-1.5832038,0.9728058,0.16053191,-0.51683974,0.14429568,-1.020898,-0.2604374,-0.32804608,0.2568764,-0.15956452,0.38474104,0.17419635,-0.05309952,-0.14713976,-0.05953903,-0.14972512,-0.40967956,0.026782105,-0.2788365,0.36099127,0.34109053,-0.24444507,-0.40951535,0.044581596,-0.47287545,0.072039686,0.52229315,0.56607014,-0.10392418,-0.44276655,0.007530099,-0.51810956,-0.2206694,0.15855262,0.36861145,-0.20329943,-0.54415506,-0.3517437,0.10329289,0.6006384,-0.4271793,-0.34545714,0.2488312,0.1578821,-0.06508234,-0.27862582,1.4885869,0.00034542382,-0.012067996,-0.3966202,0.11700202,0.6713613,-0.2216272,0.16893494,-0.28666815,0.25262934,-0.05530572,-0.34394863,-0.08128405,-0.06557629,-0.33818945,-0.28716174,0.24945119,0.11714139,0.041053854,0.14893544,-0.04562959,0.3137368,0.53571653,-0.047756065,0.40336433,-0.33220613,0.029184883,-0.14601266,-0.24583015,-0.6291389,-0.10936193,-0.090744935,0.05305233,-0.18403243,0.22832233,-0.35764062,0.4909158,0.2178576,-0.22841243,-0.087287135,0.4311157,0.32467598,0.21545702,0.11616553,-0.49496767,0.061584875,0.5368238,0.220794,0.20478651,0.60204786,0.25493443,0.15272948,-0.5706544,0.68901706,0.22405417,-0.21752635,-0.3246649,0.099874824,0.12330632,-0.034934696,-0.27623096,0.7722527,-0.2771098,-0.3730324,-0.23299243,0.9310835,-0.018166523,-0.30375862,0.16584226,-0.08854517,-0.050702423,0.021367485,0.64234996,-0.24762408,-0.042064898,0.067029804,-0.058576643,0.35574153,-0.43894023,0.54998857,-0.009465061,-0.1849606,-0.07450723,0.37736273,0.05908391,2.2946174,-0.2923868,0.069238134,-0.72583437,0.29459614,0.04706547,0.22086063,-0.25438055,-0.607907,-0.46834543,0.21770558,0.38125125,0.060138293,0.13324733,-0.092641816,-0.2787345,-0.25245172,0.24366292,0.2109863,0.1294221,0.13917601,-0.20480762,-0.28228843,-0.45936465,0.66612995,0.19247273,-0.20192252,0.0005409941,-0.26403448,0.4764393,-0.1619182,-0.4898661,0.5916407,-0.26576084,-0.29841155,-0.59415615,-0.09891355,0.5189744,0.07503787,-0.072504975,0.23930633,0.10527879,-0.39399913,-0.12850101,-0.18925351,0.33042133,-0.1269609,0.32248402,0.1025269,-0.056429483,-0.4388643,0.18040289,-0.21611786,-0.23257835,-0.17772101,0.05315272,0.33544528,-0.39899045,-0.18528126,0.16749422,5.6551266,0.060148828,-0.4889716,0.30581805,-0.10065884,0.028764728,-0.23787719,-0.65097195,-0.41563743,-0.57100725,0.17783687,-0.116818234,0.3707905,-0.0688457,-0.422953,-0.11201581,-0.5528292,-0.45634758,0.2848377,-0.43486124,-0.28006145,-0.5626631,0.45456052,-0.40685976,0.3060642,-0.0781427,0.22493857,-0.30628538,0.27323556,-0.08572262,0.50293076,-0.2087561,0.32237428,-0.5091981,-0.08957462,-0.19055781,0.075464025,0.11418621,0.06993169,-0.17868845,-0.13426918,-0.13583171,-0.2009212,0.24069837,0.0016143443,-0.084977254,0.103778504,0.42310545,0.033640727,-0.48703974,0.0934374,-0.2835296,-0.5283646,0.41081038,0.062074028,-0.30527857,0.1209573,-0.050655577,0.27736545,-0.23759995,0.3725205,-0.43647048,0.5365476,0.2201305,0.3039369,1.1987133,0.16187611,0.31060773,0.02278719,0.5603403]
3	VANS OLD SKOOL CLASSIC	2	f	118999	2026-12-05 18:15:01.241682	1796469301_master_6b13f2353b054.jpg	t	[-0.25104085,0.005492065,-0.25372848,-0.023992494,0.015192905,-0.111885235,-0.0038981866,-0.16552025,0.21974249,-0.25787482,-0.5192024,-0.5275298,0.26334202,0.07345784,-0.32729813,0.41630912,-0.22748104,0.076965064,-0.32052186,-0.55381846,0.46653092,-0.33882594,-0.36712664,0.22411859,-0.36139503,-0.28358316,-0.118935704,-0.18230242,-0.52918017,-0.28760475,-0.25812736,-0.006819088,-0.13407792,0.3108835,-0.7461954,-0.22648448,0.1144168,-0.15681899,0.14967722,1.8449901,0.1158126,-0.5109485,0.015330451,0.23516835,-0.85841125,-0.14979474,0.014176551,-0.033599913,0.06270212,0.05311109,-0.020667473,0.30416816,0.27254087,0.30919823,-0.037079044,-0.08984186,0.17663018,0.2296414,-0.10546697,0.078903794,0.3056622,0.01827002,0.24841118,-0.14262435,-0.007750867,0.36369085,-0.22963528,0.18989074,0.049241178,0.037684016,-0.082192585,0.81699693,0.43013918,0.3303549,-1.0617905,-0.12928689,0.66725624,0.014847942,0.1302869,-0.32255304,0.26610523,2.4070714,-0.2582167,-0.13129227,-0.18208343,-0.06604764,-0.3492991,0.034590237,-0.09210667,0.019532071,-0.18966326,0.1238135,0.4052903,-0.424362,0.049101382,-0.4284528,-0.14784537,-0.6335595,-0.2274872,0.24551399,-0.69057196,0.09238907,-0.4842259,0.7299491,0.11098422,-0.6110192,0.65376365,-0.12192264,-0.07403171,-0.15412137,-0.49233258,0.1433128,0.36356705,-0.2217812,-0.110539004,0.08332479,-0.097595595,-0.17256752,-0.58983237,0.5638873,0.06414294,-0.25959712,-0.12610924,0.31163856,-0.02551435,0.05150674,0.117362335,-0.8485265,-0.18177813,0.00769116,-0.18831065,0.19799307,-0.4926001,-0.04769589,0.085990764,0.27629718,0.06799771,-0.06369437,-0.33035216,0.419951,-0.3485495,0.30563107,-0.09922206,-0.26787558,-0.6652148,0.104903534,0.23754007,-0.40629548,0.04581169,0.16505516,0.369339,-0.4211536,-0.0030121654,-0.09243435,0.2810226,0.43478334,-0.53320915,0.09720941,-0.4094182,-0.02412581,-0.29274276,-0.124327555,0.1294806,-0.37820953,0.15402508,0.07502282,0.28113163,0.24387978,-0.28954378,0.1440132,-0.5230873,-0.0026628394,0.20250435,0.17024907,-0.07382918,0.123619825,-0.47044778,0.19381943,0.2658767,-0.0790281,-0.2933924,-0.040016513,0.618053,-0.04126566,-0.4422168,-0.2411733,-0.37604252,-0.025234744,0.42928356,0.28218606,-0.4424484,-0.06714114,0.14767745,-0.21897823,0.48645914,0.21516816,-0.33943677,-0.016544152,0.35300124,1.3500509,-0.47603709,-0.47633982,0.15012848,0.6639649,0.029420871,-0.15239397,-0.19785972,-0.34381187,0.0049117524,0.36028597,0.07631391,-0.27181163,0.42180106,-0.3361201,-0.16214146,0.66852,-0.23835288,0.13174032,0.44499213,-0.09143066,0.0012356676,-0.13764322,0.12927961,-0.055711403,0.115049034,-0.33919758,0.38838708,0.15052776,0.04091537,-0.1136465,-0.44588852,-0.22371002,-0.000488773,0.098822825,-0.3743201,-0.22569017,0.09849274,0.50010383,-0.2970558,-0.0052089337,0.56017774,-0.12997998,0.23907152,0.5448663,0.81190664,-0.25954923,0.30191496,-0.24794571,-0.22121593,-0.5476478,-0.35195273,-1.5868534,0.5925439,0.20872816,-0.39992267,0.022911593,-1.0908412,-0.052755307,-0.3713779,0.39514017,-0.039849848,0.19900317,0.1554079,-0.102013305,0.024863139,-0.5058202,-0.07578765,-0.08815829,-0.17063858,0.058122624,0.9298289,0.4098679,-0.24577002,-0.24850209,0.34137738,-0.34486723,0.14095068,0.45167583,0.5825906,0.040059917,-0.3582615,0.35234967,-0.41007257,-0.4500519,0.111068934,0.2182998,-0.060325257,-0.17694296,-0.31198758,-0.19431794,0.44352868,0.22824463,-0.2941857,0.045743246,0.27082896,-0.11432445,0.36871204,1.3986084,0.08548351,0.16929796,-0.1134618,0.04094617,0.109494954,-0.35788786,0.6896539,-0.14018728,-0.23231778,-0.20062068,0.12927802,-0.17329687,-0.042443804,-0.34484947,-0.57062155,0.31233615,-0.26955575,0.5911229,-0.34646207,-0.07551125,-0.05835906,0.061532877,-0.044079114,0.59025526,-0.1795487,0.1266192,0.0074898694,-0.3638312,-0.25886637,0.18639761,0.118908145,0.09668103,-0.19411306,0.024323478,-0.45568419,0.323652,0.15139768,-0.22878167,0.012289475,0.34822005,0.3399085,-0.14850113,0.18280154,-0.4005009,0.61153996,-0.17856622,0.08389843,0.12352607,0.43245247,-0.0235616,0.06155794,-0.654749,1.3894409,-0.10914585,-0.14445135,-0.5352164,-0.20523195,0.24517927,-0.3817907,0.12056912,0.3776345,0.158243,-0.37447572,0.2717783,0.9153328,0.12350393,0.050922688,-0.00088571385,-0.20021155,-0.19070353,0.5339015,0.52356577,-0.14356892,-0.4666979,0.3862377,-0.622384,0.5899342,-0.15311867,0.9063704,0.16782175,-0.12537849,0.08587067,0.37259483,0.26932698,2.2306058,-0.10616034,0.016138464,-0.91628563,0.4096293,0.2094648,0.03795008,0.0007420429,-0.2310675,-0.14651613,0.005970929,0.07501337,0.27842534,0.39699596,-0.05735918,-0.056530654,-0.43787056,0.39041334,-0.3555222,0.2743283,-0.09298085,0.09146119,-0.41013107,-0.22463523,0.8446893,-0.10130762,-0.37230963,-0.19946238,-0.050372068,0.51550865,-0.03628562,-0.36599517,0.559249,-0.48433027,-0.2782788,-0.47918943,0.045248266,0.5249892,-0.16870406,-0.04937099,-0.010630662,-0.29202235,0.15716928,-0.28089538,-0.06835487,0.45256323,-0.31345737,0.13546395,-0.04221297,-0.19030029,-0.16156091,0.041331157,0.15023592,0.32094523,0.16021693,-0.074873775,0.3864841,-0.161712,0.4650537,0.07470868,5.36525,0.1150804,-0.41980472,-0.0911078,0.1652153,-0.014134087,-0.13527256,-0.12080679,-0.13855252,-0.32284135,0.029365327,0.06748174,0.14481044,0.12240488,-0.5892255,0.03120039,-0.8444637,-0.2504289,0.11286994,-0.105146445,-0.07659121,-0.42676872,0.48230842,-0.31471354,0.005270345,0.041011,0.40835103,-0.50690335,-0.10377389,0.69609946,0.18073076,-0.00059389137,-0.12117425,-0.17200238,-0.1324711,-0.69335127,-0.09159745,0.3761409,-0.23118135,-0.05500138,0.51772183,-0.4037114,-0.30215073,0.06304804,-0.122205235,0.03083463,0.06398962,0.9530778,0.2751656,-0.28002763,0.06547006,-0.17893302,-0.07878922,0.0014360845,0.3488859,-0.08042189,0.1318881,-0.3044997,0.31314516,0.5569196,0.7136424,-0.698277,0.45150876,0.2387727,0.4081961,0.807038,-0.12160483,0.2827477,0.07145005,0.61632127]
\.


--
-- TOC entry 5456 (class 0 OID 60219)
-- Dependencies: 272
-- Data for Name: purchase_orders; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.purchase_orders (order_id, order_code, supplier_id, supplier_name, supplier_address, total_amount, status, created_by, created_at, note, request_id, staff_id) FROM stdin;
1	PO-261205-0001	1	GIÀY AUTH VIETNAM	Số 123, đường Lê Lợi, phường Hạnh Thông, TP. HCM	5280000.00	Hoàn thành	947594	2026-12-05 19:46:30.95835		4	506714
\.


--
-- TOC entry 5451 (class 0 OID 59838)
-- Dependencies: 267
-- Data for Name: reconciliation_records; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.reconciliation_records (reconciliation_id, ticket_id, reconciled_by, result, reconciled_at, note, reconciliation_code) FROM stdin;
\.


--
-- TOC entry 5460 (class 0 OID 60575)
-- Dependencies: 276
-- Data for Name: request_details; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.request_details (detail_id, request_id, variant_id, quantity, unit_price, supplier_id) FROM stdin;
7	4	2	30	110000.00	\N
8	4	3	20	99000.00	\N
21	12	2	15	110000.00	\N
22	13	2	20	110000.00	\N
23	14	2	10	110000.00	\N
24	15	2	10	110000.00	\N
26	17	2	10000	110000.00	\N
\.


--
-- TOC entry 5458 (class 0 OID 60545)
-- Dependencies: 274
-- Data for Name: requests; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.requests (request_id, request_code, request_type, supplier_id, supplier_name, manager_id, approved_id, approved_at, status, note, is_deleted, created_at, buyer_unit, buyer_address, export_type, receiver_address) FROM stdin;
4	DNPN-261205-0001	IMPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-05 19:46:17.408739	Đã duyệt		f	2026-12-05 19:46:05.397732	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	\N
12	DNX-261205-0001	EXPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-05 23:59:38.361047	Đã duyệt		f	2026-12-05 23:58:33.290851	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM
13	DNX-261205-0002	EXPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-06 00:01:58.039911	Từ chối duyệt	[Từ chối duyệt]	f	2026-12-05 23:58:58.123313	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM
15	DNX-261206-0002	EXPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-06 00:04:51.663124	Đã duyệt		f	2026-12-06 00:04:39.734125	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM
14	DNX-261206-0001	EXPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-06 00:05:04.558299	Từ chối duyệt	[Từ chối duyệt] Tồn kho không đủ	f	2026-12-06 00:04:22.915914	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM
17	DNPN-261206-0001	IMPORT	1	GIÀY AUTH VIETNAM	118999	121728	2026-12-06 01:15:03.3426	Từ chối duyệt	[Từ chối duyệt] Số lượng đề nghị nhập vượt sức chứa kho	f	2026-12-06 01:12:59.026033	Cửa hàng Giày	12 Nguyễn Văn Bảo, P. Hạnh Thông, TP.HCM	Xuất kho kiêm vận chuyển nội bộ	\N
\.


--
-- TOC entry 5432 (class 0 OID 51209)
-- Dependencies: 248
-- Data for Name: shelves; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.shelves (shelf_id, shelf_name, total_tiers, slots_per_tier, max_capacity_per_slot, layout, created_at, updated_at, is_deleted, status) FROM stdin;
2	B	4	6	4	{"1": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "2": {"01": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}], "02": [], "03": [], "04": [], "05": [], "06": []}, "3": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "4": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}}	2026-12-05 20:06:08.698674	2026-12-05 20:06:08.698674	t	t
1	A	4	6	4	{"1": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "2": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "3": {"01": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 2}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 2}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 2}], "02": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 2}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 2}], "03": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}], "04": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}], "05": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}], "06": [{"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}, {"ticket_id": 1, "created_at": "2026-12-05 20:16:05", "variant_id": 3}]}, "4": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}}	2026-12-05 20:05:59.627799	2026-12-05 20:05:59.627799	t	t
\.


--
-- TOC entry 5453 (class 0 OID 59870)
-- Dependencies: 269
-- Data for Name: suppliers; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.suppliers (supplier_id, supplier_name, address, is_deleted, created_at, phone, status) FROM stdin;
2	KHO GIÀY SỈ ABC	Số 13, đường Nguyễn Thái Sơn phường Hạnh Thông, TP. HCM	f	2026-12-05 17:58:52.289372	0126819450	t
3	KHO GIÀY XỊN	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM	t	2026-12-05 18:01:04.005492	0326819450	t
1	GIÀY AUTH VIETNAM	Số 123, đường Lê Lợi, phường Hạnh Thông, TP. HCM	f	2026-12-05 17:57:52.535377	0768194508	t
4	KHO GIÀY XỊN	Số 56/3, đường Nguyễn Văn Nghi, phường Hạnh Thông, TP. HCM	f	2026-12-05 18:14:06.996482	0326819450	t
\.


--
-- TOC entry 5435 (class 0 OID 51224)
-- Dependencies: 251
-- Data for Name: system_audit_logs; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.system_audit_logs (audit_id, user_id, action_type, table_name, target_id, old_data, new_data, created_at) FROM stdin;
1	0	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 19, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 19:40:36.778061
2	0	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 10, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 19:40:36.778061
3	947594	INSERT	tickets	1	\N	{"note": "", "status": "Chờ nhập hàng", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 19:51:17.488492
4	947594	INSERT	ticket_details	1	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 0}	2026-12-05 19:51:17.488492
5	947594	INSERT	ticket_details	2	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 2, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 3, "processed_qty": 0}	2026-12-05 19:51:17.488492
6	506714	UPDATE	tickets	1	{"note": "", "status": "Chờ nhập hàng", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:10:52.724457
7	506714	UPDATE	ticket_details	1	{"note": null, "is_diff": false, "qr_code": null, "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2", "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 30}	2026-12-05 20:11:04.231332
8	506714	UPDATE	ticket_details	2	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 2, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 3, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=3", "quantity": 20, "detail_id": 2, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 3, "processed_qty": 20}	2026-12-05 20:11:35.848028
9	506714	UPDATE	tickets	1	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:11:39.768082
10	947594	UPDATE	tickets	1	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:12:12.356986
11	506714	UPDATE	tickets	1	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:12:17.904004
58	947594	INSERT	ticket_details	6	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 0}	2026-12-06 00:12:20.800067
12	506714	UPDATE	ticket_details	1	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2", "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 30}	{"note": "hihihihihihihihih", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2", "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 30}	2026-12-05 20:12:25.351469
13	506714	UPDATE	tickets	1	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:11:39.768082", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:12:29.385022", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:12:29.385022
14	947594	INSERT	documents	1	\N	{"note": "", "file_name": "asia.jpg", "file_path": "uploads/documents/HDM_20261205_201605_bfae453e.jpg", "ticket_id": 1, "document_id": 1, "uploaded_at": "2026-12-05T20:16:05.626919", "uploaded_by": 947594, "document_code": "HDM-261205-0001", "document_type": "HOA_DON_NHAP_HANG"}	2026-12-05 20:16:05.626919
15	947594	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 20:16:05.626919
16	947594	UPDATE	ticket_details	2	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=3", "quantity": 20, "detail_id": 2, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 3, "processed_qty": 20}	{"note": "[{\\"qty\\": 4, \\"slot\\": \\"03\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"3\\"}, {\\"qty\\": 4, \\"slot\\": \\"04\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"3\\"}, {\\"qty\\": 4, \\"slot\\": \\"05\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"3\\"}, {\\"qty\\": 4, \\"slot\\": \\"06\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"3\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"2\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"3\\"}]", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=3", "quantity": 20, "detail_id": 2, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 3, "processed_qty": 20}	2026-12-05 20:16:05.626919
17	947594	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 20:16:05.626919
18	947594	UPDATE	ticket_details	1	{"note": "hihihihihihihihih", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2", "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 30}	{"note": "{\\"note\\":\\"hihihihihihihihih\\",\\"locations\\":[{\\"qty\\":4,\\"slot\\":\\"01\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"02\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"03\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"04\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"05\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"06\\",\\"tier\\":\\"2\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":4,\\"slot\\":\\"01\\",\\"tier\\":\\"3\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"},{\\"qty\\":2,\\"slot\\":\\"02\\",\\"tier\\":\\"3\\",\\"shelf_id\\":\\"1\\",\\"shelf_name\\":\\"A\\",\\"variant_id\\":\\"2\\"}]}", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2", "quantity": 30, "detail_id": 1, "ticket_id": 1, "created_at": "2026-12-05T19:51:17.488492", "variant_id": 2, "processed_qty": 30}	2026-12-05 20:16:05.626919
19	947594	UPDATE	tickets	1	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:12:29.385022", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	{"note": "", "status": "Đã hoàn thành", "is_diff": false, "order_id": 1, "staff_id": 506714, "ticket_id": 1, "batch_code": "LO-261205-0001", "created_at": "2026-12-05T19:51:17.488492", "is_deleted": false, "manager_id": 118999, "supplier_id": 1, "ticket_code": "PN-261205-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-05T20:12:29.385022", "accountant_id": 947594, "supplier_name": "GIÀY AUTH VIETNAM", "parent_ticket_id": null}	2026-12-05 20:16:05.626919
20	118999	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	2026-12-05 22:39:24.584689
21	118999	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 22:49:53.669422
22	118999	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	2026-12-05 22:49:53.669422
23	118999	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 10}	2026-12-05 22:49:53.669422
26	118999	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 22:52:38.671761
27	118999	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 10}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 22:52:38.671761
28	118999	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	2026-12-05 22:52:38.671761
29	118999	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 15}	2026-12-05 22:52:38.671761
30	947594	INSERT	tickets	2	\N	{"note": "test lập phiếu xuất", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 2, "batch_code": "LOX-261205-001", "created_at": "2026-12-05T22:58:57.752302", "is_deleted": false, "manager_id": 118999, "request_id": 5, "supplier_id": null, "ticket_code": "PX-261205-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-05 22:58:57.752302
31	947594	INSERT	ticket_details	3	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 3, "ticket_id": 2, "created_at": "2026-12-05T22:58:57.752302", "variant_id": 2, "processed_qty": 0}	2026-12-05 22:58:57.752302
32	947594	INSERT	ticket_details	4	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 4, "ticket_id": 2, "created_at": "2026-12-05T22:58:57.752302", "variant_id": 3, "processed_qty": 0}	2026-12-05 22:58:57.752302
33	947594	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 23:15:05.087242
34	947594	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 15}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 23:15:05.087242
35	947594	UPDATE	tickets	2	{"note": "test lập phiếu xuất", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 2, "batch_code": "LOX-261205-001", "created_at": "2026-12-05T22:58:57.752302", "is_deleted": false, "manager_id": 118999, "request_id": 5, "supplier_id": null, "ticket_code": "PX-261205-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "test lập phiếu xuất", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 2, "batch_code": "LOX-261205-001", "created_at": "2026-12-05T22:58:57.752302", "is_deleted": true, "manager_id": 118999, "request_id": 5, "supplier_id": null, "ticket_code": "PX-261205-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-05 23:15:05.087242
36	0	DELETE	tickets	2	{"note": "test lập phiếu xuất", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 2, "batch_code": "LOX-261205-001", "created_at": "2026-12-05T22:58:57.752302", "is_deleted": true, "manager_id": 118999, "request_id": 5, "supplier_id": null, "ticket_code": "PX-261205-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	\N	2026-12-05 23:22:03.363157
37	0	DELETE	ticket_details	3	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 3, "ticket_id": 2, "created_at": "2026-12-05T22:58:57.752302", "variant_id": 2, "processed_qty": 0}	\N	2026-12-05 23:22:03.363157
38	0	DELETE	ticket_details	4	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 4, "ticket_id": 2, "created_at": "2026-12-05T22:58:57.752302", "variant_id": 3, "processed_qty": 0}	\N	2026-12-05 23:22:03.363157
39	121728	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	2026-12-05 23:45:48.925236
40	121728	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 20}	2026-12-05 23:47:10.196599
41	0	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 20}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 20}	2026-12-05 23:57:59.143322
42	0	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 23:57:59.143322
43	0	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 20}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-05 23:58:11.793909
44	0	UPDATE	product_variants	3	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-05T18:16:18.803305", "is_deleted": false, "product_id": 3, "variant_id": 3, "import_price": 99000.00, "reserved_stock": 0}	2026-12-05 23:58:11.793909
45	121728	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	2026-12-05 23:59:38.361047
46	121728	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 15}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 25}	2026-12-06 00:04:51.663124
47	947594	INSERT	tickets	3	\N	{"note": "", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:06:12.619285
48	947594	INSERT	ticket_details	5	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 5, "ticket_id": 3, "created_at": "2026-12-06T00:06:12.619285", "variant_id": 2, "processed_qty": 0}	2026-12-06 00:06:12.619285
49	333011	UPDATE	tickets	3	{"note": "", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:06:27.597478
50	333011	UPDATE	ticket_details	5	{"note": null, "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 5, "ticket_id": 3, "created_at": "2026-12-06T00:06:12.619285", "variant_id": 2, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":3}]", "is_diff": false, "qr_code": null, "quantity": 15, "detail_id": 5, "ticket_id": 3, "created_at": "2026-12-06T00:06:12.619285", "variant_id": 2, "processed_qty": 15}	2026-12-06 00:06:48.131932
51	333011	UPDATE	tickets	3	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:06:51.95523
52	947594	UPDATE	tickets	3	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:09:54.59215
53	333011	UPDATE	tickets	3	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:10:00.83185
54	333011	UPDATE	tickets	3	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:06:51.95523", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:10:08.835407", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:10:08.835407
55	947594	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 25}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 15, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 10}	2026-12-06 00:10:44.29952
56	947594	UPDATE	tickets	3	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:10:08.835407", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đã hoàn thành", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 3, "batch_code": "LOX-261206-001", "created_at": "2026-12-06T00:06:12.619285", "is_deleted": false, "manager_id": 118999, "request_id": 12, "supplier_id": null, "ticket_code": "PX-261206-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:10:08.835407", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:10:44.29952
57	947594	INSERT	tickets	4	\N	{"note": "", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:12:20.800067
59	333011	UPDATE	tickets	4	{"note": "", "status": "Chờ xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:12:26.569821
60	333011	UPDATE	ticket_details	6	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":1}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 10}	2026-12-06 00:13:07.000734
61	333011	UPDATE	ticket_details	6	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":1}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 10}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 11}	2026-12-06 00:13:15.297869
62	333011	UPDATE	ticket_details	6	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 11}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 9}	2026-12-06 00:13:22.577632
63	333011	UPDATE	ticket_details	6	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 9}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-04\\",\\"qty\\":1},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-06\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":1}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 6, "ticket_id": 4, "created_at": "2026-12-06T00:12:20.800067", "variant_id": 2, "processed_qty": 10}	2026-12-06 00:13:33.681284
64	333011	UPDATE	tickets	4	{"note": "", "status": "Đang xử lý", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": null, "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:13:35.845317", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:13:35.845317
65	947594	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 15, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 10}	{"sku": "NI-NAF1-WHI-41", "size": "41", "color": "WHITE", "stock": 5, "status": true, "created_at": "2026-12-05T18:16:10.380745", "is_deleted": false, "product_id": 1, "variant_id": 2, "import_price": 110000.00, "reserved_stock": 0}	2026-12-06 00:14:01.430201
66	947594	UPDATE	tickets	4	{"note": "", "status": "Chờ lập biên bản", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:13:35.845317", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	{"note": "", "status": "Đã hoàn thành", "is_diff": false, "order_id": null, "staff_id": 333011, "ticket_id": 4, "batch_code": "LOX-261206-002", "created_at": "2026-12-06T00:12:20.800067", "is_deleted": false, "manager_id": 118999, "request_id": 15, "supplier_id": null, "ticket_code": "PX-261206-0002", "ticket_type": "EXPORT", "completed_at": "2026-12-06T00:13:35.845317", "accountant_id": 947594, "supplier_name": null, "parent_ticket_id": null}	2026-12-06 00:14:01.430201
\.


--
-- TOC entry 5437 (class 0 OID 51232)
-- Dependencies: 253
-- Data for Name: ticket_details; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.ticket_details (detail_id, ticket_id, variant_id, quantity, processed_qty, created_at, qr_code, note, is_diff) FROM stdin;
2	1	3	20	20	2026-12-05 19:51:17.488492	https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=3	[{"qty": 4, "slot": "03", "tier": "3", "shelf_id": "1", "shelf_name": "A", "variant_id": "3"}, {"qty": 4, "slot": "04", "tier": "3", "shelf_id": "1", "shelf_name": "A", "variant_id": "3"}, {"qty": 4, "slot": "05", "tier": "3", "shelf_id": "1", "shelf_name": "A", "variant_id": "3"}, {"qty": 4, "slot": "06", "tier": "3", "shelf_id": "1", "shelf_name": "A", "variant_id": "3"}, {"qty": 4, "slot": "01", "tier": "2", "shelf_id": "2", "shelf_name": "B", "variant_id": "3"}]	f
1	1	2	30	30	2026-12-05 19:51:17.488492	https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=1&vid=2	{"note":"hihihihihihihihih","locations":[{"qty":4,"slot":"01","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"02","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"03","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"04","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"05","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"06","tier":"2","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":4,"slot":"01","tier":"3","shelf_id":"1","shelf_name":"A","variant_id":"2"},{"qty":2,"slot":"02","tier":"3","shelf_id":"1","shelf_name":"A","variant_id":"2"}]}	f
5	3	2	15	15	2026-12-06 00:06:12.619285	\N	[{"shelf_id":"1","slot_code":"2-01","qty":4},{"shelf_id":"1","slot_code":"2-02","qty":4},{"shelf_id":"1","slot_code":"2-03","qty":4},{"shelf_id":"1","slot_code":"2-04","qty":3}]	f
6	4	2	10	10	2026-12-06 00:12:20.800067	\N	[{"shelf_id":"1","slot_code":"2-04","qty":1},{"shelf_id":"1","slot_code":"2-05","qty":4},{"shelf_id":"1","slot_code":"2-06","qty":4},{"shelf_id":"1","slot_code":"3-01","qty":1}]	f
\.


--
-- TOC entry 5439 (class 0 OID 51242)
-- Dependencies: 255
-- Data for Name: ticket_import_temp; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.ticket_import_temp (temp_id, ticket_id, variant_id, expected_qty, actual_qty, scanned_image, status, discrepancy_type, note, staff_id, created_at, putaway_locations, is_diff, qr_code) FROM stdin;
\.


--
-- TOC entry 5441 (class 0 OID 51253)
-- Dependencies: 257
-- Data for Name: tickets; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.tickets (ticket_id, ticket_code, ticket_type, status, manager_id, staff_id, created_at, batch_code, completed_at, is_deleted, is_diff, supplier_name, parent_ticket_id, note, supplier_id, accountant_id, order_id, request_id) FROM stdin;
1	PN-261205-0001	IMPORT	Đã hoàn thành	118999	506714	2026-12-05 19:51:17.488492	LO-261205-0001	2026-12-05 20:12:29.385022	f	f	GIÀY AUTH VIETNAM	\N		1	947594	1	\N
3	PX-261206-0001	EXPORT	Đã hoàn thành	118999	333011	2026-12-06 00:06:12.619285	LOX-261206-001	2026-12-06 00:10:08.835407	f	f	\N	\N		\N	947594	\N	12
4	PX-261206-0002	EXPORT	Đã hoàn thành	118999	333011	2026-12-06 00:12:20.800067	LOX-261206-002	2026-12-06 00:13:35.845317	f	f	\N	\N		\N	947594	\N	15
\.


--
-- TOC entry 5443 (class 0 OID 51263)
-- Dependencies: 259
-- Data for Name: transactions; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.transactions (transaction_id, transaction_type, variant_id, quantity, user_id, reference_id, created_at) FROM stdin;
1	IMPORT	3	20	506714	PN-261205-0001	2026-12-05 20:16:05.626919
2	IMPORT	2	30	506714	PN-261205-0001	2026-12-05 20:16:05.626919
3	EXPORT	2	15	333011	PX-261206-0001	2026-12-06 00:10:44.29952
4	EXPORT	2	10	333011	PX-261206-0002	2026-12-06 00:14:01.430201
\.


--
-- TOC entry 5446 (class 0 OID 51271)
-- Dependencies: 262
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.users (user_id, password_hash, full_name, role, status, created_at, is_deleted, phone_number, address) FROM stdin;
138222	$2y$10$VdzcwyYojuQCtGNWBD1HzOFLdBHknI34vFzXTtPe9yEheiZXytK/a	Phan Quốc Kiệt	MANAGER	t	2026-03-31 13:12:46.232382	f	0901234500	23 Lê Lợi, Phường Bến Thành, Quận 1, TP.HCM
506714	$2y$10$LSkU2aKw6vyCyoeHyA15Pe.kP/JFhR32K8Xa4838MKapz/CMtLNwG	Phan Kiet	STAFF	t	2026-03-31 13:12:46.232382	f	0933445566	10 Hoàng Diệu, Quận Ba Đình, Hà Nội
118999	$2y$10$Fc3.PnmFidTPOJMbbgPDUeXX40mn6qiOxtL9xczs7O8rCaOCox/SK	Nguyễn Anh Tuấn	MANAGER	t	2026-04-26 23:43:26.305638	f	0901234512	245 Dương Quảng Hàm, Gò Vấp, TP.CHM
698489	$2y$10$VdzcwyYojuQCtGNWBD1HzOFLdBHknI34vFzXTtPe9yEheiZXytK/a	Mai Văn Vũ	ADMIN	t	2026-05-22 23:57:40.470946	f	0123456980	23 Lê Lợi, Phường Bến Thành, Quận 1, TP.HCM
333011	$2y$10$MIlF4hYtfwwlUYGyvv7.T.Ki2xiXFPPNOiWI.zXMVomiKf9YvoTa6	Trần Thị Yến	STAFF	t	2026-03-31 13:12:46.232382	f	0901234500	85 Nguyễn Huệ, Quận Ninh Kiều, Cần Thơ
121728	$2y$10$l4JU6SbUFp0czgIorvq6ZOqepa3j.l9ewKTWQ9q90z7w64ik7zKPq	OWNER 01	OWNER	t	2026-12-04 12:03:23.790033	f	\N	\N
947594	$2y$10$BOOHAf8t2sCW5qR1dNsa9efQIH9FRU42vve4kIoUMyzpFmgpaNWQ2	KETOAN 01	ACCOUNTANT	t	2026-12-04 12:04:50.035044	f	\N	\N
\.


--
-- TOC entry 5464 (class 0 OID 60765)
-- Dependencies: 280
-- Data for Name: warehouse_record_details; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.warehouse_record_details (record_detail_id, record_id, variant_id, expected_qty, actual_qty, note) FROM stdin;
1	1	2	30	30	hihihihihihihihih
2	1	3	20	20	
3	2	2	15	15	[{"shelf_id":"1","slot_code":"2-01","qty":4},{"shelf_id":"1","slot_code":"2-02","qty":4},{"shelf_id":"1","slot_code":"2-03","qty":4},{"shelf_id":"1","slot_code":"2-04","qty":3}]
4	3	2	10	10	[{"shelf_id":"1","slot_code":"2-04","qty":1},{"shelf_id":"1","slot_code":"2-05","qty":4},{"shelf_id":"1","slot_code":"2-06","qty":4},{"shelf_id":"1","slot_code":"3-01","qty":1}]
\.


--
-- TOC entry 5462 (class 0 OID 60741)
-- Dependencies: 278
-- Data for Name: warehouse_records; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.warehouse_records (record_id, record_code, record_type, ticket_id, staff_id, status, confirmed_at, note) FROM stdin;
1	BBN-261205-0001	IMPORT	1	506714	Hoàn thành	2026-12-05 20:16:05.626919	
2	BBX-261206-0001	EXPORT	3	333011	Hoàn thành	2026-12-06 00:10:44.29952	
3	BBX-261206-0002	EXPORT	4	333011	Hoàn thành	2026-12-06 00:14:01.430201	
\.


--
-- TOC entry 5473 (class 0 OID 0)
-- Dependencies: 240
-- Name: categories_category_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.categories_category_id_seq', 17, true);


--
-- TOC entry 5474 (class 0 OID 0)
-- Dependencies: 270
-- Name: categories_category_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.categories_category_id_seq1', 3, true);


--
-- TOC entry 5475 (class 0 OID 0)
-- Dependencies: 264
-- Name: documents_document_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.documents_document_id_seq', 1, true);


--
-- TOC entry 5476 (class 0 OID 0)
-- Dependencies: 243
-- Name: product_variants_variant_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.product_variants_variant_id_seq', 42, true);


--
-- TOC entry 5477 (class 0 OID 0)
-- Dependencies: 244
-- Name: product_variants_variant_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.product_variants_variant_id_seq1', 3, true);


--
-- TOC entry 5478 (class 0 OID 0)
-- Dependencies: 246
-- Name: products_product_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.products_product_id_seq', 39, true);


--
-- TOC entry 5479 (class 0 OID 0)
-- Dependencies: 247
-- Name: products_product_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.products_product_id_seq1', 3, true);


--
-- TOC entry 5480 (class 0 OID 0)
-- Dependencies: 271
-- Name: purchase_orders_order_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.purchase_orders_order_id_seq', 1, true);


--
-- TOC entry 5481 (class 0 OID 0)
-- Dependencies: 266
-- Name: reconciliation_records_reconciliation_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.reconciliation_records_reconciliation_id_seq', 1, false);


--
-- TOC entry 5482 (class 0 OID 0)
-- Dependencies: 275
-- Name: request_details_detail_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.request_details_detail_id_seq', 26, true);


--
-- TOC entry 5483 (class 0 OID 0)
-- Dependencies: 273
-- Name: requests_request_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.requests_request_id_seq', 17, true);


--
-- TOC entry 5484 (class 0 OID 0)
-- Dependencies: 249
-- Name: shelves_shelf_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.shelves_shelf_id_seq', 2, true);


--
-- TOC entry 5485 (class 0 OID 0)
-- Dependencies: 250
-- Name: shelves_shelf_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.shelves_shelf_id_seq1', 1, false);


--
-- TOC entry 5486 (class 0 OID 0)
-- Dependencies: 268
-- Name: suppliers_supplier_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.suppliers_supplier_id_seq', 4, true);


--
-- TOC entry 5487 (class 0 OID 0)
-- Dependencies: 252
-- Name: system_audit_logs_audit_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.system_audit_logs_audit_id_seq', 66, true);


--
-- TOC entry 5488 (class 0 OID 0)
-- Dependencies: 254
-- Name: ticket_details_detail_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.ticket_details_detail_id_seq', 6, true);


--
-- TOC entry 5489 (class 0 OID 0)
-- Dependencies: 256
-- Name: ticket_import_temp_temp_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.ticket_import_temp_temp_id_seq', 3, true);


--
-- TOC entry 5490 (class 0 OID 0)
-- Dependencies: 258
-- Name: tickets_ticket_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.tickets_ticket_id_seq', 4, true);


--
-- TOC entry 5491 (class 0 OID 0)
-- Dependencies: 260
-- Name: transactions_transaction_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.transactions_transaction_id_seq', 617, true);


--
-- TOC entry 5492 (class 0 OID 0)
-- Dependencies: 261
-- Name: transactions_transaction_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.transactions_transaction_id_seq1', 4, true);


--
-- TOC entry 5493 (class 0 OID 0)
-- Dependencies: 263
-- Name: users_user_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.users_user_id_seq', 51, true);


--
-- TOC entry 5494 (class 0 OID 0)
-- Dependencies: 279
-- Name: warehouse_record_details_record_detail_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.warehouse_record_details_record_detail_id_seq', 4, true);


--
-- TOC entry 5495 (class 0 OID 0)
-- Dependencies: 277
-- Name: warehouse_records_record_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.warehouse_records_record_id_seq', 3, true);


--
-- TOC entry 5169 (class 2606 OID 51292)
-- Name: categories categories_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (category_id);


--
-- TOC entry 5200 (class 2606 OID 59744)
-- Name: documents documents_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_pkey PRIMARY KEY (document_id);


--
-- TOC entry 5173 (class 2606 OID 51294)
-- Name: product_variants product_variants_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_pkey PRIMARY KEY (variant_id);


--
-- TOC entry 5175 (class 2606 OID 51296)
-- Name: product_variants product_variants_sku_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_sku_key UNIQUE (sku);


--
-- TOC entry 5177 (class 2606 OID 51298)
-- Name: products products_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_pkey PRIMARY KEY (product_id);


--
-- TOC entry 5212 (class 2606 OID 60230)
-- Name: purchase_orders purchase_orders_order_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_order_code_key UNIQUE (order_code);


--
-- TOC entry 5214 (class 2606 OID 60228)
-- Name: purchase_orders purchase_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_pkey PRIMARY KEY (order_id);


--
-- TOC entry 5205 (class 2606 OID 59846)
-- Name: reconciliation_records reconciliation_records_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.reconciliation_records
    ADD CONSTRAINT reconciliation_records_pkey PRIMARY KEY (reconciliation_id);


--
-- TOC entry 5207 (class 2606 OID 60787)
-- Name: reconciliation_records reconciliation_records_reconciliation_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.reconciliation_records
    ADD CONSTRAINT reconciliation_records_reconciliation_code_key UNIQUE (reconciliation_code);


--
-- TOC entry 5222 (class 2606 OID 60581)
-- Name: request_details request_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.request_details
    ADD CONSTRAINT request_details_pkey PRIMARY KEY (detail_id);


--
-- TOC entry 5217 (class 2606 OID 60556)
-- Name: requests requests_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.requests
    ADD CONSTRAINT requests_pkey PRIMARY KEY (request_id);


--
-- TOC entry 5219 (class 2606 OID 60558)
-- Name: requests requests_request_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.requests
    ADD CONSTRAINT requests_request_code_key UNIQUE (request_code);


--
-- TOC entry 5179 (class 2606 OID 51300)
-- Name: shelves shelves_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.shelves
    ADD CONSTRAINT shelves_pkey PRIMARY KEY (shelf_id);


--
-- TOC entry 5181 (class 2606 OID 51302)
-- Name: shelves shelves_shelf_name_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.shelves
    ADD CONSTRAINT shelves_shelf_name_key UNIQUE (shelf_name);


--
-- TOC entry 5209 (class 2606 OID 59878)
-- Name: suppliers suppliers_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_pkey PRIMARY KEY (supplier_id);


--
-- TOC entry 5183 (class 2606 OID 51304)
-- Name: system_audit_logs system_audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.system_audit_logs
    ADD CONSTRAINT system_audit_logs_pkey PRIMARY KEY (audit_id);


--
-- TOC entry 5185 (class 2606 OID 51306)
-- Name: ticket_details ticket_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_pkey PRIMARY KEY (detail_id);


--
-- TOC entry 5187 (class 2606 OID 51308)
-- Name: ticket_import_temp ticket_import_temp_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT ticket_import_temp_pkey PRIMARY KEY (temp_id);


--
-- TOC entry 5192 (class 2606 OID 51310)
-- Name: tickets tickets_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_pkey PRIMARY KEY (ticket_id);


--
-- TOC entry 5194 (class 2606 OID 51312)
-- Name: tickets tickets_ticket_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_ticket_code_key UNIQUE (ticket_code);


--
-- TOC entry 5196 (class 2606 OID 51314)
-- Name: transactions transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_pkey PRIMARY KEY (transaction_id);


--
-- TOC entry 5198 (class 2606 OID 51316)
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (user_id);


--
-- TOC entry 5232 (class 2606 OID 60775)
-- Name: warehouse_record_details warehouse_record_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_record_details
    ADD CONSTRAINT warehouse_record_details_pkey PRIMARY KEY (record_detail_id);


--
-- TOC entry 5227 (class 2606 OID 60751)
-- Name: warehouse_records warehouse_records_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_records
    ADD CONSTRAINT warehouse_records_pkey PRIMARY KEY (record_id);


--
-- TOC entry 5229 (class 2606 OID 60753)
-- Name: warehouse_records warehouse_records_record_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_records
    ADD CONSTRAINT warehouse_records_record_code_key UNIQUE (record_code);


--
-- TOC entry 5170 (class 1259 OID 61383)
-- Name: idx_categories_supplier_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_categories_supplier_id ON public.categories USING btree (supplier_id);


--
-- TOC entry 5201 (class 1259 OID 59755)
-- Name: idx_documents_ticket_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_documents_ticket_id ON public.documents USING btree (ticket_id);


--
-- TOC entry 5202 (class 1259 OID 59756)
-- Name: idx_documents_type; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_documents_type ON public.documents USING btree (document_type);


--
-- TOC entry 5210 (class 1259 OID 60464)
-- Name: idx_purchase_orders_request; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_purchase_orders_request ON public.purchase_orders USING btree (request_id);


--
-- TOC entry 5203 (class 1259 OID 59857)
-- Name: idx_reconciliation_records_ticket_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_reconciliation_records_ticket_id ON public.reconciliation_records USING btree (ticket_id);


--
-- TOC entry 5220 (class 1259 OID 60593)
-- Name: idx_request_details_req; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_request_details_req ON public.request_details USING btree (request_id);


--
-- TOC entry 5215 (class 1259 OID 60592)
-- Name: idx_requests_type_status; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_requests_type_status ON public.requests USING btree (request_type, status);


--
-- TOC entry 5188 (class 1259 OID 60465)
-- Name: idx_tickets_order; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_tickets_order ON public.tickets USING btree (order_id);


--
-- TOC entry 5189 (class 1259 OID 59733)
-- Name: idx_tickets_parent_ticket_id; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_tickets_parent_ticket_id ON public.tickets USING btree (parent_ticket_id);


--
-- TOC entry 5190 (class 1259 OID 60063)
-- Name: idx_tickets_status_type; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_tickets_status_type ON public.tickets USING btree (ticket_type, status);


--
-- TOC entry 5230 (class 1259 OID 60792)
-- Name: idx_warehouse_record_details_rec; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_warehouse_record_details_rec ON public.warehouse_record_details USING btree (record_id);


--
-- TOC entry 5223 (class 1259 OID 60791)
-- Name: idx_warehouse_records_staff; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_warehouse_records_staff ON public.warehouse_records USING btree (staff_id);


--
-- TOC entry 5224 (class 1259 OID 60790)
-- Name: idx_warehouse_records_ticket; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_warehouse_records_ticket ON public.warehouse_records USING btree (ticket_id);


--
-- TOC entry 5225 (class 1259 OID 60789)
-- Name: idx_warehouse_records_type; Type: INDEX; Schema: public; Owner: postgres
--

CREATE INDEX idx_warehouse_records_type ON public.warehouse_records USING btree (record_type);


--
-- TOC entry 5171 (class 1259 OID 51317)
-- Name: unique_category_name_active; Type: INDEX; Schema: public; Owner: postgres
--

CREATE UNIQUE INDEX unique_category_name_active ON public.categories USING btree (category_name) WHERE (is_deleted = false);


--
-- TOC entry 5270 (class 2620 OID 51318)
-- Name: categories trg_audit_categories; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_categories AFTER INSERT OR DELETE OR UPDATE ON public.categories FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5277 (class 2620 OID 59858)
-- Name: documents trg_audit_documents; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_documents AFTER INSERT OR DELETE OR UPDATE ON public.documents FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5271 (class 2620 OID 51319)
-- Name: product_variants trg_audit_product_variants; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_product_variants AFTER INSERT OR DELETE OR UPDATE ON public.product_variants FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5273 (class 2620 OID 51320)
-- Name: products trg_audit_products; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_products AFTER INSERT OR DELETE OR UPDATE ON public.products FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5278 (class 2620 OID 59861)
-- Name: reconciliation_records trg_audit_reconciliation_records; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_reconciliation_records AFTER INSERT OR DELETE OR UPDATE ON public.reconciliation_records FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5274 (class 2620 OID 51321)
-- Name: ticket_details trg_audit_ticket_details; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_ticket_details AFTER INSERT OR DELETE OR UPDATE ON public.ticket_details FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5275 (class 2620 OID 51322)
-- Name: tickets trg_audit_tickets; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_tickets AFTER INSERT OR DELETE OR UPDATE ON public.tickets FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5276 (class 2620 OID 51323)
-- Name: users trg_audit_users; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_users AFTER INSERT OR DELETE OR UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5272 (class 2620 OID 51324)
-- Name: product_variants trg_clean_shelf_layout_on_delete; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_clean_shelf_layout_on_delete AFTER DELETE OR UPDATE ON public.product_variants FOR EACH ROW EXECUTE FUNCTION public.fn_clean_variant_from_shelves();


--
-- TOC entry 5233 (class 2606 OID 61378)
-- Name: categories categories_supplier_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_supplier_id_fkey FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id) ON DELETE SET NULL;


--
-- TOC entry 5252 (class 2606 OID 59745)
-- Name: documents documents_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_ticket_id_fkey FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5253 (class 2606 OID 59750)
-- Name: documents documents_uploaded_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_uploaded_by_fkey FOREIGN KEY (uploaded_by) REFERENCES public.users(user_id) ON DELETE SET NULL;


--
-- TOC entry 5234 (class 2606 OID 51325)
-- Name: categories fk_categories_created_by; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT fk_categories_created_by FOREIGN KEY (created_by) REFERENCES public.users(user_id);


--
-- TOC entry 5240 (class 2606 OID 51330)
-- Name: ticket_import_temp fk_temp_staff; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_staff FOREIGN KEY (staff_id) REFERENCES public.users(user_id);


--
-- TOC entry 5241 (class 2606 OID 51335)
-- Name: ticket_import_temp fk_temp_ticket; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_ticket FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5242 (class 2606 OID 51340)
-- Name: ticket_import_temp fk_temp_variant; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_variant FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5235 (class 2606 OID 51345)
-- Name: product_variants product_variants_product_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_product_id_fkey FOREIGN KEY (product_id) REFERENCES public.products(product_id) ON DELETE CASCADE;


--
-- TOC entry 5236 (class 2606 OID 51350)
-- Name: products products_category_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_fkey FOREIGN KEY (category_id) REFERENCES public.categories(category_id);


--
-- TOC entry 5237 (class 2606 OID 51355)
-- Name: products products_created_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_created_by_fkey FOREIGN KEY (created_by) REFERENCES public.users(user_id);


--
-- TOC entry 5256 (class 2606 OID 60243)
-- Name: purchase_orders purchase_orders_created_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_created_by_fkey FOREIGN KEY (created_by) REFERENCES public.users(user_id) ON DELETE SET NULL;


--
-- TOC entry 5257 (class 2606 OID 60594)
-- Name: purchase_orders purchase_orders_request_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_request_id_fkey FOREIGN KEY (request_id) REFERENCES public.requests(request_id) ON DELETE SET NULL;


--
-- TOC entry 5258 (class 2606 OID 60452)
-- Name: purchase_orders purchase_orders_staff_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_staff_id_fkey FOREIGN KEY (staff_id) REFERENCES public.users(user_id);


--
-- TOC entry 5259 (class 2606 OID 60238)
-- Name: purchase_orders purchase_orders_supplier_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_supplier_id_fkey FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id) ON DELETE SET NULL;


--
-- TOC entry 5254 (class 2606 OID 59852)
-- Name: reconciliation_records reconciliation_records_reconciled_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.reconciliation_records
    ADD CONSTRAINT reconciliation_records_reconciled_by_fkey FOREIGN KEY (reconciled_by) REFERENCES public.users(user_id) ON DELETE SET NULL;


--
-- TOC entry 5255 (class 2606 OID 59847)
-- Name: reconciliation_records reconciliation_records_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.reconciliation_records
    ADD CONSTRAINT reconciliation_records_ticket_id_fkey FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5263 (class 2606 OID 60582)
-- Name: request_details request_details_request_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.request_details
    ADD CONSTRAINT request_details_request_id_fkey FOREIGN KEY (request_id) REFERENCES public.requests(request_id) ON DELETE CASCADE;


--
-- TOC entry 5264 (class 2606 OID 61116)
-- Name: request_details request_details_supplier_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.request_details
    ADD CONSTRAINT request_details_supplier_id_fkey FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id);


--
-- TOC entry 5265 (class 2606 OID 60587)
-- Name: request_details request_details_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.request_details
    ADD CONSTRAINT request_details_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5260 (class 2606 OID 60569)
-- Name: requests requests_approved_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.requests
    ADD CONSTRAINT requests_approved_id_fkey FOREIGN KEY (approved_id) REFERENCES public.users(user_id);


--
-- TOC entry 5261 (class 2606 OID 60564)
-- Name: requests requests_manager_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.requests
    ADD CONSTRAINT requests_manager_id_fkey FOREIGN KEY (manager_id) REFERENCES public.users(user_id);


--
-- TOC entry 5262 (class 2606 OID 60559)
-- Name: requests requests_supplier_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.requests
    ADD CONSTRAINT requests_supplier_id_fkey FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id);


--
-- TOC entry 5238 (class 2606 OID 51360)
-- Name: ticket_details ticket_details_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_ticket_id_fkey FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5239 (class 2606 OID 51365)
-- Name: ticket_details ticket_details_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5243 (class 2606 OID 60211)
-- Name: tickets tickets_accountant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_accountant_id_fkey FOREIGN KEY (accountant_id) REFERENCES public.users(user_id) ON DELETE SET NULL;


--
-- TOC entry 5244 (class 2606 OID 51370)
-- Name: tickets tickets_manager_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_manager_id_fkey FOREIGN KEY (manager_id) REFERENCES public.users(user_id);


--
-- TOC entry 5245 (class 2606 OID 60457)
-- Name: tickets tickets_order_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_order_id_fkey FOREIGN KEY (order_id) REFERENCES public.purchase_orders(order_id);


--
-- TOC entry 5246 (class 2606 OID 59721)
-- Name: tickets tickets_parent_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_parent_ticket_id_fkey FOREIGN KEY (parent_ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE SET NULL;


--
-- TOC entry 5247 (class 2606 OID 61677)
-- Name: tickets tickets_request_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_request_id_fkey FOREIGN KEY (request_id) REFERENCES public.requests(request_id) ON DELETE RESTRICT;


--
-- TOC entry 5248 (class 2606 OID 51375)
-- Name: tickets tickets_staff_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_staff_id_fkey FOREIGN KEY (staff_id) REFERENCES public.users(user_id);


--
-- TOC entry 5249 (class 2606 OID 59879)
-- Name: tickets tickets_supplier_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_supplier_id_fkey FOREIGN KEY (supplier_id) REFERENCES public.suppliers(supplier_id) ON DELETE SET NULL;


--
-- TOC entry 5250 (class 2606 OID 51380)
-- Name: transactions transactions_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(user_id);


--
-- TOC entry 5251 (class 2606 OID 51385)
-- Name: transactions transactions_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE CASCADE;


--
-- TOC entry 5268 (class 2606 OID 60776)
-- Name: warehouse_record_details warehouse_record_details_record_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_record_details
    ADD CONSTRAINT warehouse_record_details_record_id_fkey FOREIGN KEY (record_id) REFERENCES public.warehouse_records(record_id) ON DELETE CASCADE;


--
-- TOC entry 5269 (class 2606 OID 60781)
-- Name: warehouse_record_details warehouse_record_details_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_record_details
    ADD CONSTRAINT warehouse_record_details_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5266 (class 2606 OID 60759)
-- Name: warehouse_records warehouse_records_staff_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_records
    ADD CONSTRAINT warehouse_records_staff_id_fkey FOREIGN KEY (staff_id) REFERENCES public.users(user_id) ON DELETE SET NULL;


--
-- TOC entry 5267 (class 2606 OID 60754)
-- Name: warehouse_records warehouse_records_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.warehouse_records
    ADD CONSTRAINT warehouse_records_ticket_id_fkey FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5471 (class 0 OID 0)
-- Dependencies: 26
-- Name: SCHEMA public; Type: ACL; Schema: -; Owner: postgres
--

REVOKE USAGE ON SCHEMA public FROM PUBLIC;


-- Completed on 2026-12-06 01:16:05

--
-- PostgreSQL database dump complete
--

\unrestrict H7wiXHFdTQrX1XUXbMphSkFj5a4jIyoy0ATnkFsGzOGqifezRIwlcY6SR8ObTiR


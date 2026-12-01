--
-- PostgreSQL database dump
--

\restrict woBsmXaUlTPMM4I2hFtBj6rNOcii7be5fZK9k2Dc3ufZ0Q4YXcOS3ojHbIflY3q

-- Dumped from database version 17.9
-- Dumped by pg_dump version 17.9

-- Started on 2026-12-01 18:37:52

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
-- TOC entry 5327 (class 0 OID 0)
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
-- TOC entry 5329 (class 0 OID 0)
-- Dependencies: 2
-- Name: EXTENSION vector; Type: COMMENT; Schema: -; Owner: 
--

COMMENT ON EXTENSION vector IS 'vector data type and ivfflat and hnsw access methods';


--
-- TOC entry 282 (class 1255 OID 51172)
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
-- TOC entry 276 (class 1255 OID 51173)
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
-- TOC entry 278 (class 1255 OID 51174)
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

--
-- TOC entry 240 (class 1259 OID 51175)
-- Name: ai_forecasts_forecast_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.ai_forecasts_forecast_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.ai_forecasts_forecast_id_seq OWNER TO postgres;

--
-- TOC entry 241 (class 1259 OID 51176)
-- Name: categories_category_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.categories_category_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.categories_category_id_seq OWNER TO postgres;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 242 (class 1259 OID 51177)
-- Name: categories; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.categories (
    category_id integer DEFAULT nextval('public.categories_category_id_seq'::regclass) NOT NULL,
    category_name character varying(100) NOT NULL,
    description text,
    created_by integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    is_deleted boolean DEFAULT false,
    logo character varying(255) DEFAULT NULL::character varying,
    status boolean DEFAULT true
);


ALTER TABLE public.categories OWNER TO postgres;

--
-- TOC entry 243 (class 1259 OID 51187)
-- Name: inventory_inventory_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.inventory_inventory_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.inventory_inventory_id_seq OWNER TO postgres;

--
-- TOC entry 244 (class 1259 OID 51188)
-- Name: pending_imports_approval_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.pending_imports_approval_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.pending_imports_approval_id_seq OWNER TO postgres;

--
-- TOC entry 245 (class 1259 OID 51189)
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
    reserved_stock integer DEFAULT 0
);


ALTER TABLE public.product_variants OWNER TO postgres;

--
-- TOC entry 246 (class 1259 OID 51197)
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
-- TOC entry 247 (class 1259 OID 51198)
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
-- TOC entry 248 (class 1259 OID 51199)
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
-- TOC entry 249 (class 1259 OID 51207)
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
-- TOC entry 250 (class 1259 OID 51208)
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
-- TOC entry 251 (class 1259 OID 51209)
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
-- TOC entry 252 (class 1259 OID 51222)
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
-- TOC entry 253 (class 1259 OID 51223)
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
-- TOC entry 254 (class 1259 OID 51224)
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
-- TOC entry 255 (class 1259 OID 51230)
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
-- TOC entry 256 (class 1259 OID 51231)
-- Name: system_logs_log_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.system_logs_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.system_logs_log_id_seq OWNER TO postgres;

--
-- TOC entry 257 (class 1259 OID 51232)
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
-- TOC entry 258 (class 1259 OID 51241)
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
-- TOC entry 259 (class 1259 OID 51242)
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
-- TOC entry 260 (class 1259 OID 51252)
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
-- TOC entry 261 (class 1259 OID 51253)
-- Name: tickets; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.tickets (
    ticket_id integer NOT NULL,
    ticket_code character varying(50) NOT NULL,
    ticket_type character varying(20) NOT NULL,
    status character varying(20) DEFAULT 'PENDING'::character varying,
    manager_id integer NOT NULL,
    staff_id integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    batch_code character varying(100),
    completed_at timestamp without time zone,
    is_deleted boolean DEFAULT false,
    is_diff boolean DEFAULT false,
    CONSTRAINT tickets_status_check CHECK (((status)::text = ANY (ARRAY[('PENDING'::character varying)::text, ('PROCESSING'::character varying)::text, ('PAUSED'::character varying)::text, ('COMPLETED'::character varying)::text, ('COMPLETE_DIFF'::character varying)::text]))),
    CONSTRAINT tickets_ticket_type_check CHECK (((ticket_type)::text = ANY (ARRAY[('IMPORT'::character varying)::text, ('EXPORT'::character varying)::text])))
);


ALTER TABLE public.tickets OWNER TO postgres;

--
-- TOC entry 262 (class 1259 OID 51262)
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
-- TOC entry 263 (class 1259 OID 51263)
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
-- TOC entry 264 (class 1259 OID 51269)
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
-- TOC entry 265 (class 1259 OID 51270)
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
-- TOC entry 266 (class 1259 OID 51271)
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
    CONSTRAINT users_role_check CHECK (((role)::text = ANY (ARRAY[('MANAGER'::character varying)::text, ('STAFF'::character varying)::text, ('ADMIN'::character varying)::text])))
);


ALTER TABLE public.users OWNER TO postgres;

--
-- TOC entry 267 (class 1259 OID 51280)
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
-- TOC entry 5296 (class 0 OID 51177)
-- Dependencies: 242
-- Data for Name: categories; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.categories (category_id, category_name, description, created_by, created_at, is_deleted, logo, status) FROM stdin;
4	Vans	Vans brand shoes	138222	2026-03-31 13:12:46.232382	f	logo_van.jpg	t
5	Converse	Converse brand shoes	138222	2026-03-31 13:12:46.232382	f	logo_converse.jpg	t
11	Puma	\N	138222	2026-03-31 13:12:46.232382	f	logo_puma.jpg	t
3	Jordan	Jordan brand shoes	138222	2026-03-31 13:12:46.232382	f	logo_jordan.jpg	t
2	Adidas	Adidas brand shoes	138222	2026-03-31 13:12:46.232382	f	logo_adidas.jpg	t
17	brand_test	\N	138222	2026-05-23 00:50:59.71931	t	brand_test_1780349251.jpg	f
1	Nike	Nike brand shoes	138222	2026-03-31 13:12:46.232382	f	nike_1780349655.jpg	t
\.


--
-- TOC entry 5299 (class 0 OID 51189)
-- Dependencies: 245
-- Data for Name: product_variants; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.product_variants (variant_id, product_id, size, color, is_deleted, created_at, stock, status, sku, reserved_stock) FROM stdin;
6	4	40	WHITE	f	2026-11-28 22:43:25.397478	20	t	AD-ASV-WHI-40	0
3	2	40	WHITE	f	2026-11-28 22:41:29.655118	18	t	NI-NBPL-WHI-40	0
5	5	40	BLACK	f	2026-11-28 22:43:05.810341	10	t	VA-VOSC-BLA-40	0
4	3	40	WHITE	f	2026-11-28 22:41:54.784002	30	t	AD-SO-WHI-40	0
1	1	40	WHITE	f	2026-11-26 21:07:42.021326	29	t	NI-NAF1-WHI-40	0
7	3	42	BLACK	f	2026-12-01 16:43:54.862322	20	t	AD-SO-BLA-42	0
2	1	42	WHITE	f	2026-11-28 22:41:07.186249	30	t	NI-NAF1-WHI-42	0
\.


--
-- TOC entry 5302 (class 0 OID 51199)
-- Dependencies: 248
-- Data for Name: products; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.products (product_id, product_name, category_id, is_deleted, created_by, created_at, product_image, status, image_embedding) FROM stdin;
1	Nike Air Force 1	1	f	118999	2026-11-26 21:07:33.190295	1795702053_master_6b083d252e77d.jpg	t	[-0.32350117,0.15551573,-0.16278401,0.20277801,-0.1203551,-0.076072045,0.17781958,-0.3488571,0.0015504491,-0.45143694,-0.2506093,-0.4837121,0.0796521,0.4990356,-0.10509989,0.014563292,-0.35451818,0.36795703,-0.18747227,-0.43074548,0.24799651,0.29010066,-0.4910961,0.11014768,-0.34142146,-0.21004702,-0.5804106,-0.017754566,-0.43252712,-0.29496282,-0.4069665,-0.3440134,0.11898148,0.3731999,-0.26578474,-0.26250678,-0.3269424,-0.14772055,0.1848591,2.3248959,0.018400589,-0.17786676,0.052811947,0.31991786,-0.3838769,-0.052694395,0.17400111,-0.15479219,0.24888375,0.37211162,0.54776794,0.46329156,0.56138885,-0.25608793,-0.31473053,0.12942731,0.3206277,0.14854705,-0.1526601,0.12894315,0.23771787,-0.1651457,0.11538239,-0.56694007,-0.061903663,0.88145345,0.20003238,-0.01316601,0.23197336,-0.18508479,-0.058840327,0.62236744,0.2965914,0.48359752,-0.97885823,-0.42864522,0.5918609,0.062088363,-0.06944688,-0.49889985,-0.5267043,2.2160084,-0.1954597,0.166803,-0.20590231,0.14685383,-0.8740569,-0.1047474,-0.17605272,-0.16405797,-0.6093833,0.050128497,0.47287163,-0.3975576,0.04625014,-0.36917913,-0.15712625,-0.35356444,-0.32026637,0.556538,-0.7523316,-0.3498188,-0.19687673,0.12692145,0.09487145,-0.97005236,0.58568287,-0.36745027,0.3001136,0.43448028,-0.21501541,0.08736275,0.48558268,0.098863095,-0.04077316,-0.06467432,-0.31778038,-0.46217152,-0.66322744,0.44964698,-0.118466586,0.12769307,0.043381,0.12506306,0.061316866,-0.25239223,-0.5212083,-0.53247434,0.022820612,-0.15625194,-0.15954278,0.091187075,-0.49078622,-0.35165223,0.23174244,0.4556932,-0.10573259,0.27583542,0.03928647,0.2917175,-0.1951903,0.050692968,0.114954665,-0.3878468,-0.28851795,-0.1017166,0.44015843,-0.3614308,0.17383221,0.0073820353,0.40501922,-0.3555317,-0.016836967,-0.28937662,0.345025,0.10962593,-0.37044665,0.061871916,-0.121079616,-0.39163876,-0.90410274,0.17468172,-0.40986863,-0.00536263,0.45735016,0.5579566,-0.06527187,0.3502028,-0.36734644,-0.086446196,-0.03733299,-0.22187681,-0.1399186,0.7290305,0.14298844,0.14193992,-0.48600954,0.1942063,-0.31176203,0.22644019,-0.11155344,-0.058858544,0.06592816,0.42432737,-0.07455959,-0.4019248,0.03544183,0.14911208,0.1593241,0.45951432,-0.18404895,-0.109806806,0.4167057,0.23998725,0.14507656,0.08968194,0.32152858,-0.3535468,0.37232912,0.9657664,-0.5130298,-0.55544376,-0.124291085,0.03655617,0.23710449,-0.13310981,0.22233568,-0.30628,0.041789852,0.3286151,0.01967023,0.13340633,-0.08357802,-0.0021184273,-0.4055934,0.3580696,-0.41853884,-0.10340988,0.2832491,0.072105534,0.015366511,-0.22582138,0.43180954,-0.19070102,-0.05009254,-0.15935318,-0.3552734,0.051236913,0.20149136,0.05677026,-0.20537339,-0.13954212,0.13690948,-0.21720478,-0.70500135,0.3669036,0.24114683,0.31976178,-0.44064745,-0.2762873,0.5184436,-0.2020465,0.08937754,0.0003176611,0.016242687,0.093152896,0.33441353,-0.3356728,0.102986984,-0.1781222,-0.6580961,-0.9940793,1.022505,0.31374633,-0.50435364,0.083890185,-0.59464645,-0.24413365,-0.017137371,0.15104496,0.1956208,-0.016212652,-0.0028156769,0.043698397,-0.2611013,0.096549585,-0.17726378,-0.18238397,0.19203782,0.020614835,0.566312,0.3342003,-0.5644245,-0.26820365,-0.042189386,-0.6625428,0.252754,0.45339802,0.6296297,-0.17162386,-0.82237285,-0.19335485,-0.3070656,-0.4102481,-0.21659032,0.042015623,-0.18690997,-0.09051861,-0.279347,0.35815644,0.4338004,-0.35489428,-0.40654036,0.07840352,0.41178134,0.06146303,0.15629718,0.88426965,0.24283019,-0.038359083,-0.41379175,0.50592655,0.5040519,-0.2156176,0.45749435,-0.314028,0.13014232,-0.19613722,0.03982111,0.08972822,-0.24155134,-0.21382792,-0.72064924,0.03425574,-0.33697718,-0.009254068,-0.08264734,0.02061225,0.06808958,0.33322144,-0.02371384,0.6588063,0.0007353425,-0.056379117,-0.2058483,-0.14974588,-0.44699606,-0.2894416,-0.26975915,0.2357794,-0.022777034,0.28169325,-0.34090778,0.24757326,-0.018143917,0.004401434,0.09002735,0.31596142,0.62186736,0.2023515,0.00488146,-0.61622816,0.5361115,0.5202307,0.39344183,0.13078497,0.41870302,0.011188179,0.0023541823,-0.46868154,0.85261476,-0.27179036,-0.102416515,-0.7141329,-0.27315006,0.48809004,-0.2655706,0.0507304,0.2563064,-0.12261613,-0.35604915,-0.16317391,1.0096222,0.304681,-0.22020082,-0.31581753,-0.07009562,-0.3748408,0.0850334,0.6508953,-0.09369403,-0.08001598,0.12736347,-0.32591233,0.494378,-0.34239748,0.55485916,0.25762522,0.009034229,-0.26089883,0.27626133,-0.043330297,1.4654615,-0.3558276,0.15626751,-0.6351107,0.092395335,-0.21070755,0.09622061,-0.1469824,-0.5434681,-0.45587197,0.13815516,-0.17030774,0.22979319,0.5293136,0.092946425,-0.31161675,-0.48704648,0.38804498,0.03798885,0.16587526,-0.029157674,-0.0930168,-0.1308341,-0.28635147,0.5437018,0.13574259,-0.19786774,-0.11931022,-0.4916809,0.07603172,-0.35589153,-0.4268509,0.59199136,-0.46699056,-0.31955963,-0.4532469,-0.2892213,0.66563386,-0.21234761,-0.10678602,0.22100666,0.41989532,-0.18527845,-0.21568504,0.07583609,0.32768685,-0.047668613,0.009057984,0.06991862,-0.18042774,-0.45101726,0.33852276,0.17053446,-0.3020278,-0.14783084,-0.03970071,0.30103666,-0.20914185,0.022762991,0.10065334,5.7437453,-0.21550226,-0.45955855,0.54552287,-0.2967361,0.20350212,-0.005374722,-0.4419684,-0.2804608,-0.6944805,0.13305439,0.04756913,0.3277376,0.24317478,-0.29977039,-0.29237524,-0.61200935,-0.42103323,-0.004723617,-0.4770537,-0.45802402,-0.41668543,0.28220046,-0.47168145,0.1552864,0.3159938,0.1755143,-0.29473013,-0.059435107,0.08446428,0.42754486,-0.1111176,-0.042119466,-0.78528374,0.32646036,-0.34925243,0.09137547,0.29461467,-0.079355635,-0.12800059,0.052506626,0.023542594,-0.18624786,-0.0077968165,0.09064689,-0.279839,0.04644846,0.17657354,0.06691005,-0.09030567,0.06639358,-0.21964765,-0.6693223,0.39186373,0.12601918,0.23487613,0.09589698,-0.3246973,0.29166815,0.30280355,0.6010594,-0.46762586,0.35575625,0.5438373,0.1625107,1.2073822,0.18518424,0.10056936,0.20992541,0.53317815]
2	Nike Blazer Phantom Low	1	f	138222	2026-11-28 22:41:18.117257	1795880478_master_6b0af61e1ca3f.jpg	t	[-0.03054114,-0.22781986,0.14519154,0.44294384,-0.14434762,0.13010882,0.14574006,-0.1564379,0.28706014,-0.32669088,-0.43667957,-0.1614964,0.34614277,0.11550732,0.048940934,0.14300364,-0.061762966,0.19286829,0.23822565,-0.10730755,0.35143423,0.25855833,-0.1753179,0.09812698,-0.1780416,-0.0029024421,-0.491108,0.18404016,-0.34529376,-0.43511286,-0.44693798,0.007758569,-0.08358883,0.23537984,-0.59067816,-0.3217868,-0.33409342,-0.18549366,-0.015977763,2.2381203,0.28741425,-0.11608831,-0.17127095,0.042850547,-0.55735826,-0.09791587,0.025911968,-0.35194707,0.33558303,0.011971064,-0.096062094,0.20174894,0.35479793,-0.30249074,-0.11783546,0.27710682,0.36032173,0.19629799,-0.2952506,-0.023035565,0.5803843,-0.37538728,0.43336052,-0.4602979,-0.22714178,0.87194264,0.19677667,-0.017993396,-0.044129267,-0.19506305,-0.024882171,0.7334442,0.05001144,0.52461874,-0.9150344,-0.24550352,0.8072559,-0.011641661,-0.10429603,-0.14186773,-0.5237249,2.1070719,-0.3551727,0.063090004,0.23726043,-0.1447265,-0.76385874,-0.14348105,-0.25476798,-0.33617532,-0.20056124,0.15036626,0.44929576,-0.3491019,0.12994274,-0.35237873,-0.007475119,-0.23307742,-0.47293922,0.39185423,-0.46214148,-0.12958215,-0.10771048,0.4379929,0.42923594,-0.7482703,0.7611978,-0.46006408,0.0017088577,0.4952522,-0.24024045,0.118796475,0.37401858,-0.2890172,-0.05576135,-0.04051808,-0.623118,-0.16136798,-0.46306434,0.22043628,0.24884164,-0.16506751,0.06718671,0.58133256,0.15277167,0.13008508,-0.5533241,-0.8020611,0.3162875,-0.24083722,-0.040539738,0.20968784,-0.5384298,-0.15474415,0.07030555,0.09530589,-0.068892874,0.39180097,-0.20050567,-0.024477126,-0.24904217,-0.015292719,0.031074027,-0.22819255,-0.7917586,-0.16196898,0.43721294,-0.19102451,0.0407242,0.23419943,0.31114787,-0.14868785,-0.034688227,-0.46831626,0.6570977,0.08132825,-0.3724689,0.0242197,-0.148068,-0.60955626,-0.6062816,0.21927637,-0.10548049,-0.05597416,0.50200534,0.5620136,0.2374809,0.24424721,-0.10583207,0.10244578,-0.2479259,-0.104991585,-0.06425713,0.6247585,0.6478362,-0.10291611,-0.70746166,0.00538736,-0.6983251,0.18381926,-0.18197206,-0.15412243,0.097714216,0.35023612,-0.22560047,-0.38145402,0.008629599,0.12726136,0.33425257,0.456057,-0.06358427,0.15603542,0.52754897,0.04707938,0.55467546,-0.18241741,0.16703607,-0.3106791,-0.02423383,0.80694765,-0.47606915,-0.13621578,-0.19975284,0.1130834,0.18373819,-0.17942542,0.20874453,-0.5585922,0.097590506,0.3829639,0.4341691,0.19050555,0.21081485,0.14419805,-0.47326395,0.25279018,-0.06399102,-0.19229871,0.3507918,0.14999112,-0.13108535,-0.19791739,0.21033488,0.09282515,-0.15188667,-0.19334242,-0.16768292,0.16131824,0.11576535,-0.14615048,-0.011263099,-0.1413103,0.03269971,-0.19534336,-0.5086829,0.14373037,0.35642648,0.5903655,-0.5115652,-0.08746479,0.6363525,-0.16403362,0.077555284,0.09650025,-0.5019312,0.06252347,0.06330916,-0.5348588,0.19099517,-0.04746445,-0.4025642,-1.5832038,0.9728058,0.16053191,-0.51683974,0.14429568,-1.020898,-0.2604374,-0.32804608,0.2568764,-0.15956452,0.38474104,0.17419635,-0.05309952,-0.14713976,-0.05953903,-0.14972512,-0.40967956,0.026782105,-0.2788365,0.36099127,0.34109053,-0.24444507,-0.40951535,0.044581596,-0.47287545,0.072039686,0.52229315,0.56607014,-0.10392418,-0.44276655,0.007530099,-0.51810956,-0.2206694,0.15855262,0.36861145,-0.20329943,-0.54415506,-0.3517437,0.10329289,0.6006384,-0.4271793,-0.34545714,0.2488312,0.1578821,-0.06508234,-0.27862582,1.4885869,0.00034542382,-0.012067996,-0.3966202,0.11700202,0.6713613,-0.2216272,0.16893494,-0.28666815,0.25262934,-0.05530572,-0.34394863,-0.08128405,-0.06557629,-0.33818945,-0.28716174,0.24945119,0.11714139,0.041053854,0.14893544,-0.04562959,0.3137368,0.53571653,-0.047756065,0.40336433,-0.33220613,0.029184883,-0.14601266,-0.24583015,-0.6291389,-0.10936193,-0.090744935,0.05305233,-0.18403243,0.22832233,-0.35764062,0.4909158,0.2178576,-0.22841243,-0.087287135,0.4311157,0.32467598,0.21545702,0.11616553,-0.49496767,0.061584875,0.5368238,0.220794,0.20478651,0.60204786,0.25493443,0.15272948,-0.5706544,0.68901706,0.22405417,-0.21752635,-0.3246649,0.099874824,0.12330632,-0.034934696,-0.27623096,0.7722527,-0.2771098,-0.3730324,-0.23299243,0.9310835,-0.018166523,-0.30375862,0.16584226,-0.08854517,-0.050702423,0.021367485,0.64234996,-0.24762408,-0.042064898,0.067029804,-0.058576643,0.35574153,-0.43894023,0.54998857,-0.009465061,-0.1849606,-0.07450723,0.37736273,0.05908391,2.2946174,-0.2923868,0.069238134,-0.72583437,0.29459614,0.04706547,0.22086063,-0.25438055,-0.607907,-0.46834543,0.21770558,0.38125125,0.060138293,0.13324733,-0.092641816,-0.2787345,-0.25245172,0.24366292,0.2109863,0.1294221,0.13917601,-0.20480762,-0.28228843,-0.45936465,0.66612995,0.19247273,-0.20192252,0.0005409941,-0.26403448,0.4764393,-0.1619182,-0.4898661,0.5916407,-0.26576084,-0.29841155,-0.59415615,-0.09891355,0.5189744,0.07503787,-0.072504975,0.23930633,0.10527879,-0.39399913,-0.12850101,-0.18925351,0.33042133,-0.1269609,0.32248402,0.1025269,-0.056429483,-0.4388643,0.18040289,-0.21611786,-0.23257835,-0.17772101,0.05315272,0.33544528,-0.39899045,-0.18528126,0.16749422,5.6551266,0.060148828,-0.4889716,0.30581805,-0.10065884,0.028764728,-0.23787719,-0.65097195,-0.41563743,-0.57100725,0.17783687,-0.116818234,0.3707905,-0.0688457,-0.422953,-0.11201581,-0.5528292,-0.45634758,0.2848377,-0.43486124,-0.28006145,-0.5626631,0.45456052,-0.40685976,0.3060642,-0.0781427,0.22493857,-0.30628538,0.27323556,-0.08572262,0.50293076,-0.2087561,0.32237428,-0.5091981,-0.08957462,-0.19055781,0.075464025,0.11418621,0.06993169,-0.17868845,-0.13426918,-0.13583171,-0.2009212,0.24069837,0.0016143443,-0.084977254,0.103778504,0.42310545,0.033640727,-0.48703974,0.0934374,-0.2835296,-0.5283646,0.41081038,0.062074028,-0.30527857,0.1209573,-0.050655577,0.27736545,-0.23759995,0.3725205,-0.43647048,0.5365476,0.2201305,0.3039369,1.1987133,0.16187611,0.31060773,0.02278719,0.5603403]
3	Samba OG	2	f	138222	2026-11-28 22:41:47.46985	1795880507_master_6b0af63b72b79.jpg	t	[-0.25232595,0.025416587,0.22237277,-0.002505578,-0.019409256,0.14425576,0.06270438,-0.3501664,0.0818409,-0.22480759,-0.3842945,-0.1696999,0.18885288,-0.0088521615,-0.016452827,0.05205816,0.41175416,0.25089806,-0.39672902,-0.4759434,0.40610972,0.37876847,0.0061384905,0.50647247,-0.5020858,-0.36732304,-0.5151251,0.26214784,-0.29438743,-0.3326814,-0.26228392,-0.0017109849,0.005030105,0.4292507,-0.62983316,0.3303343,-0.12447368,-0.1712056,-0.28487867,2.685022,0.008882921,-0.053140216,0.024103517,-0.13552706,-0.5739921,-0.100818455,0.11056236,-0.3282944,0.13354018,0.60467714,0.11089529,0.4150475,0.04721047,0.25390977,-0.10110167,0.1376543,0.23841748,0.50505805,-0.24402103,0.20128788,0.23266797,-0.4341053,0.2164394,-0.25694466,0.37046957,1.0666265,0.07786041,0.25220236,0.19716233,0.062763624,0.21981327,0.5908965,0.22587013,0.7444995,-0.21403904,-0.4866386,0.27682805,0.1474982,0.19138679,-0.3207958,-0.43093562,1.579285,-0.4174749,0.3159448,0.1846998,0.014534725,-0.8034678,0.18236193,0.13388646,0.048267156,0.021144988,-0.033903584,0.6924588,-0.46764308,0.0066124685,-0.24031942,-0.08453904,-0.38778627,-0.4096042,0.31358045,-0.66707075,0.027675055,0.021429846,0.90162206,0.1791952,-0.7940176,0.6874026,-0.02455239,-0.073450595,0.49804193,-0.5038918,0.029606216,0.31267142,-0.55219257,-0.2731076,-0.010319024,-0.17859684,0.066382825,-0.14999448,0.350428,0.37908733,-0.166989,-0.21808043,0.017698064,-0.2619264,-0.2111444,-0.19869044,-0.6291051,0.004275934,-0.43356308,0.11568631,0.40227705,-0.26860926,0.12752019,0.31783494,0.16340542,-0.21169397,0.33483547,-0.042119984,-0.24592242,0.06498613,0.074079774,0.2547578,0.02777497,-0.36264852,0.36250484,-0.08499165,-0.24567749,0.18351448,0.46030456,0.64198875,-0.06505413,0.28963733,-0.25273845,0.4225867,0.3310755,-0.22663131,-0.24602821,0.20680776,-0.13667291,-0.7492967,0.14658006,0.36069155,0.49066246,0.47067973,0.13300902,0.60751,0.4781987,-0.62618697,-0.09120473,-0.18669163,-0.6743852,-0.2607707,-0.019770797,0.17119065,-0.018680884,-0.5608455,-0.044843204,-0.6711024,-0.23695916,-0.19603086,-0.28583184,0.18668555,0.3414834,-0.46021602,-0.21742149,-0.39261317,-0.015147347,0.23273942,0.03202363,-0.21418722,-0.20131977,0.55594385,0.23166125,0.21210568,0.07887543,0.10728511,-0.030413855,0.3008847,0.58644855,-0.65807986,-0.24857709,0.20097184,0.15900254,0.19546284,-0.17503248,-0.20606254,-0.092877984,-0.0358002,0.85493296,0.019889707,0.12718895,0.30252895,0.1966764,-0.23624538,0.08290219,0.077584945,-0.13721174,-0.011699524,-0.0029248535,-0.2644766,-0.000911233,-0.05686729,-0.020971887,-0.13350499,-0.14969026,-0.16305572,0.11411356,0.21474496,-0.054646414,0.21740603,0.38949606,-0.3189357,-0.02886496,-0.4817385,0.18239066,0.28363937,0.07364702,-0.5539236,-0.22641739,0.8510432,-0.25167426,0.27389702,0.3380009,-0.88418144,-0.31410044,0.29442692,-0.25834298,0.16268562,-0.29907268,-0.26511106,-1.7085365,0.68960655,-0.08461455,-0.13230923,-0.014952325,-0.97172374,0.1365914,-0.51419157,0.16047348,-0.6872835,0.15013331,0.27893084,-0.085473984,0.07684593,-0.34017077,-0.13508153,-0.3580745,-0.22674097,-0.042614326,0.7942176,0.37428176,0.0711036,-0.34963864,0.19920777,-0.4853372,0.4527917,0.07838344,0.26107478,-0.0052595884,-0.39712125,0.3703111,-0.38228732,0.11257809,0.019918945,0.3391473,-0.37716573,-0.20806307,-0.18561456,0.2396383,0.4864019,0.0814066,-0.3829672,0.26706964,0.25527304,-0.42632368,-0.18759882,1.5874431,0.064353384,-0.12085026,0.069772735,0.0064924965,0.72502625,-0.0866099,0.3921464,-0.05319257,0.13207667,-0.4126508,0.10135857,0.18197717,-0.2550374,-0.30305588,-0.66159433,0.36726046,-0.17267877,0.5194427,-0.20489053,0.058656346,0.109876804,0.39247677,0.059318334,0.3640129,0.5245253,0.4874552,0.06377922,-0.23898783,-0.77099335,-0.13121481,0.117043614,0.38336927,-0.013777342,0.22723638,-0.43088213,0.24489926,0.04693463,-0.39923352,-0.07359321,0.3643678,0.061378364,0.40435067,0.2626985,-0.41587332,0.07305572,0.65729034,0.0066028833,-0.06751804,0.23914324,0.119677074,0.15344977,-0.40370527,1.3865087,-0.0682369,-0.20110396,-0.38019305,0.22241479,0.40372407,-0.38237992,-0.10768845,0.6591905,-0.040690664,-0.28508988,-0.022370212,0.9836503,0.3049455,-0.3365206,0.23144741,-0.5206196,-0.18691027,0.28529638,1.0487561,-0.41307542,-0.4944453,0.07780054,-0.3429435,0.77505565,-0.67283666,0.33955938,0.12837626,-0.041779533,0.22988923,0.48643586,-0.111063585,1.355462,-0.28348476,-0.12694633,-0.4464999,0.32452554,-0.27167207,0.4456168,0.05017634,-0.53404206,-0.08774075,0.17476276,0.06612836,0.32372943,0.42192662,0.22079943,0.053968932,-0.4109884,0.22829117,-0.11739592,0.3084533,0.43793163,0.07238188,-0.52065754,-0.10744939,0.550602,-0.13091366,-0.10095698,-0.5809459,-0.2597427,0.4315925,-0.19124593,-0.44533032,0.017980501,-0.36249933,-0.2652297,-0.5423823,-0.17282158,0.5252641,0.15437107,-0.23227796,0.32462975,0.1308923,0.06047226,-0.16649595,-0.25905243,0.12398259,0.117015034,0.11116839,0.27312914,-0.20936452,-0.5487994,-0.043802552,0.18072286,-0.070107624,-0.25764948,-0.039619356,0.48846585,-0.24042614,0.097956195,0.38290662,5.8536754,0.5209252,-0.69220954,0.22017579,0.047534186,0.25649017,-0.31267065,-0.29360342,-0.39836562,-0.56921947,0.20048231,0.043285675,0.08332388,-0.014993943,-0.40227756,0.3329124,-0.16649017,-0.61277854,-0.22217847,-0.582953,-0.020764781,-0.084941,0.14865121,-0.085028686,0.2506967,-0.070121124,0.43260774,0.033064723,0.2828578,-0.09772645,0.35647827,-0.18532898,-0.05001482,-0.5768012,0.22068316,-0.4032442,-0.03226365,0.019634752,-0.35361594,-0.37364256,-0.08697379,-0.15794568,-0.07830277,0.2714569,-0.30590767,0.074389026,-0.04200764,0.2280723,-0.111849666,0.19147637,0.23447229,-0.2503182,-0.25244695,-0.108409435,-0.09459311,-0.04209818,0.10358753,-0.26968184,-0.008215936,0.07232352,0.45888716,-0.78904784,0.20351133,0.35068098,0.18066806,1.0207156,0.15007348,0.16472489,0.09193118,0.2676692]
4	Adidas Superstar Vintage	2	f	138222	2026-11-28 22:42:40.219938	1795880560_master_6b0af67035b47.jpg	t	[0.25611052,-0.12936136,0.126101,0.08802058,0.16509828,-0.0025142543,-0.005002618,0.10646744,0.23790403,-0.13870959,-0.15916197,-0.3145535,0.026314711,0.21419145,-0.10855836,0.2914163,-0.11248194,0.16036162,-0.1632612,-0.49622047,0.5211382,0.14983205,0.10921158,0.3281468,-0.27183273,-0.53180635,-0.18105876,0.17655014,0.0019391337,-0.46526715,-0.28433427,-0.24174723,0.09751837,0.33210725,-0.79162943,0.27909535,0.039235715,-0.2589184,-0.19271447,2.5005991,-0.14839996,-0.2979921,-0.018470807,0.13608634,-0.52772063,-0.0032062475,0.12326428,-0.24247368,0.26770815,0.3598644,0.16809513,0.66119516,-0.25002676,0.44852367,-0.27950555,0.046870306,0.27647424,0.4295641,-0.13300787,-0.027029091,0.048947897,-0.18211597,0.17484552,-0.3400866,0.0642456,0.5824271,-0.10260656,0.088256225,0.2426461,0.07886566,0.1149652,0.7378586,0.35849655,0.84646887,-0.70829487,0.007872034,0.54048795,0.03971748,0.31631583,-0.422269,-0.14207642,1.4602282,-0.45741427,0.18965775,0.0921477,0.13281405,-0.4494503,0.07665059,0.10189175,-0.108095005,-0.008738942,-0.29097,0.59516525,-0.4299651,-0.12839527,-0.1589285,0.13288511,-0.39496776,-0.41339028,0.34382746,-0.59048176,0.16453886,-0.09054138,0.8410707,0.30239293,-0.7109455,0.456814,-0.08597586,0.13971102,0.43968546,-0.30711487,0.0058665816,0.26278564,-0.3422147,-0.22435994,0.045537625,-0.21292475,-0.12597282,-0.3649811,0.23641859,0.1675974,0.031199139,0.020658618,0.53533757,0.1725915,0.06460558,-0.08897826,-0.882866,-0.19443405,-0.05962805,0.09951624,0.15536027,-0.4910675,0.20135786,0.18795091,-0.02479495,-0.24613068,0.26107407,-0.2957811,-0.116067015,0.2505019,0.1477188,0.1419816,-0.13495561,0.04637354,0.15447229,0.20793657,-0.58115005,-0.013859954,0.7200885,0.7221773,-0.34430242,0.3658773,-0.16294503,0.23725736,0.52283674,-0.5274489,0.007548973,0.17183106,-0.13719386,-0.75739187,0.19377579,0.13219649,0.16175932,0.38399714,0.08245643,0.19384444,0.48424813,-0.4035985,0.07657592,-0.0035436002,-0.32194632,-0.22369741,0.10878111,0.056069724,-0.044026997,-0.61673236,0.038333118,-0.088014826,0.43710357,-0.17913796,-0.113373436,0.26977068,0.17987983,-0.43908417,-0.27688172,-0.29233086,-0.19422881,-0.11813213,0.4822156,-0.42344198,-0.19859865,0.25018916,-0.023958512,0.3012197,0.13797018,-0.10535169,0.1044216,0.17818396,0.88892347,-0.6786,-0.2458511,-0.02924887,0.17551008,-0.0363644,-0.15790017,-0.17512748,-0.2493535,0.063438125,0.7453034,0.15663584,0.13900612,0.20662975,0.13158107,-0.12016784,0.076936595,-0.008937389,-0.273303,0.058452822,-0.006126345,-0.33177534,0.12553877,-0.095780894,-0.26337206,0.025444595,-0.21991584,0.015527348,-0.14124005,0.33422154,-0.10643036,-0.03150044,0.018016461,-0.11690979,-0.018289693,-0.42954844,0.036021218,0.24473423,0.31083623,-0.6042037,-0.18503554,0.6466425,-0.2628046,0.098307334,0.22378999,-0.33887672,-0.33415937,0.20751134,-0.31950694,0.1651238,-0.35597923,-0.28658217,-1.8160493,0.80472535,0.24988444,-0.31654602,-0.34120056,-0.9686104,0.5420289,-0.30329525,-0.19913018,-0.46595964,-0.10017769,0.35110253,-0.17133628,0.07936014,-0.19287634,-0.3445886,-0.03716813,0.11547361,-0.06271371,0.8632605,0.56706667,0.30289835,-0.4750543,0.0412305,-0.36625183,0.69407946,0.11857172,0.09724284,-0.22338247,-0.698138,0.22334558,-0.47149438,0.09226529,0.10008456,0.41995832,-0.41449085,-0.35155782,-0.28261626,0.13233745,0.45506844,0.1653316,0.01389038,-0.041735105,0.14576901,-0.16489625,-0.072790444,1.7524596,-0.07664825,0.11431274,-0.20323786,0.10870986,0.80820423,0.0914249,0.17788067,0.04691951,0.10980545,-0.18882874,0.0038619079,0.25441462,-0.23909813,-0.25331342,-0.4331157,0.08889553,-0.14273417,0.32719952,-0.24712731,0.29265,0.16258708,0.29449186,0.018564183,0.41419443,0.22735378,0.30768344,0.23660164,-0.16062012,-0.37377623,-0.048409335,0.019951552,0.44921654,0.12385597,0.14325875,-0.55908483,0.25422218,0.012038998,-0.3280014,0.02984336,0.3168839,0.31423363,0.2011707,0.2557605,-0.35359225,0.3283485,0.4786597,0.1880171,-0.12754616,0.35187724,-0.1289818,0.08556369,-0.6195714,1.001406,-0.0064660627,-0.062430657,0.01400194,0.26049855,0.40095726,-0.069225475,-0.3474608,0.35361677,0.08327486,-0.5817526,-0.14121664,0.96043974,0.16735911,-0.15454243,0.21016596,-0.49716514,-0.18689686,0.38230205,0.8354694,-0.29513198,-0.6175499,0.13643464,-0.41207403,0.78942823,-0.61953574,1.302178,0.2800694,-0.0050924607,0.12985355,0.15556094,-0.1798423,2.0114107,-0.07389624,-0.36708036,-0.63143605,-0.119243905,-0.05584512,0.31259835,-0.07852932,-0.28789487,-0.11908397,0.028620588,-0.037402317,0.061831333,0.42089784,0.13716002,0.117120504,-0.5117192,0.42603952,-0.15593748,0.2030171,0.35373363,0.04448005,-0.520242,-0.27871263,0.7328519,-0.21413061,0.38696077,-0.5098834,-0.063335076,0.82417727,-0.015223935,-0.14176103,0.101900294,-0.45302042,-0.17869496,-0.6259157,-0.25391138,0.5960661,0.06767822,0.101815514,0.3861768,0.08046283,-0.10298396,-0.10950797,-0.006928433,0.17476076,0.1366361,0.15270668,0.4107464,-0.14204574,-0.2177826,0.019819556,0.1962759,0.14275661,-0.138792,0.3602007,0.36663634,0.00146061,0.10796268,0.29883587,6.3532114,0.42565817,-0.5192653,0.41354302,0.26809317,0.21377122,-0.22099322,-0.36262676,-0.2616064,-0.44526672,-0.09524722,0.09999428,-0.17132981,0.0035232678,-0.41380003,0.16742349,-0.37090778,-0.25772813,0.03964949,-0.43125743,-0.14699633,-0.18651266,0.4746766,-0.23204264,0.13801707,0.13222557,0.060049485,-0.0054736733,-0.027775235,-0.05199802,0.34856048,-0.16911346,-0.44346374,-0.695132,0.09866133,-0.37937793,0.10919088,-0.04579401,-0.01549349,-0.4056194,-0.1322432,0.035115115,-0.09972104,0.16593075,-0.054139722,0.28135762,-0.04643585,0.29840654,-0.1667889,0.0059092212,0.21886618,-0.059960097,-0.5188207,0.27672145,0.03552448,-0.37194327,0.15110837,-0.29755,-0.042525,-0.049165398,0.6528004,-0.904857,0.2286553,0.7105243,0.026558898,0.7445464,-0.064957194,0.3235973,0.09563738,0.14979915]
5	VANS OLD SKOOL CLASSIC	4	f	138222	2026-11-28 22:42:58.18096	1795880578_master_6b0af6822c324.jpg	t	[-0.25104085,0.005492065,-0.25372848,-0.023992494,0.015192905,-0.111885235,-0.0038981866,-0.16552025,0.21974249,-0.25787482,-0.5192024,-0.5275298,0.26334202,0.07345784,-0.32729813,0.41630912,-0.22748104,0.076965064,-0.32052186,-0.55381846,0.46653092,-0.33882594,-0.36712664,0.22411859,-0.36139503,-0.28358316,-0.118935704,-0.18230242,-0.52918017,-0.28760475,-0.25812736,-0.006819088,-0.13407792,0.3108835,-0.7461954,-0.22648448,0.1144168,-0.15681899,0.14967722,1.8449901,0.1158126,-0.5109485,0.015330451,0.23516835,-0.85841125,-0.14979474,0.014176551,-0.033599913,0.06270212,0.05311109,-0.020667473,0.30416816,0.27254087,0.30919823,-0.037079044,-0.08984186,0.17663018,0.2296414,-0.10546697,0.078903794,0.3056622,0.01827002,0.24841118,-0.14262435,-0.007750867,0.36369085,-0.22963528,0.18989074,0.049241178,0.037684016,-0.082192585,0.81699693,0.43013918,0.3303549,-1.0617905,-0.12928689,0.66725624,0.014847942,0.1302869,-0.32255304,0.26610523,2.4070714,-0.2582167,-0.13129227,-0.18208343,-0.06604764,-0.3492991,0.034590237,-0.09210667,0.019532071,-0.18966326,0.1238135,0.4052903,-0.424362,0.049101382,-0.4284528,-0.14784537,-0.6335595,-0.2274872,0.24551399,-0.69057196,0.09238907,-0.4842259,0.7299491,0.11098422,-0.6110192,0.65376365,-0.12192264,-0.07403171,-0.15412137,-0.49233258,0.1433128,0.36356705,-0.2217812,-0.110539004,0.08332479,-0.097595595,-0.17256752,-0.58983237,0.5638873,0.06414294,-0.25959712,-0.12610924,0.31163856,-0.02551435,0.05150674,0.117362335,-0.8485265,-0.18177813,0.00769116,-0.18831065,0.19799307,-0.4926001,-0.04769589,0.085990764,0.27629718,0.06799771,-0.06369437,-0.33035216,0.419951,-0.3485495,0.30563107,-0.09922206,-0.26787558,-0.6652148,0.104903534,0.23754007,-0.40629548,0.04581169,0.16505516,0.369339,-0.4211536,-0.0030121654,-0.09243435,0.2810226,0.43478334,-0.53320915,0.09720941,-0.4094182,-0.02412581,-0.29274276,-0.124327555,0.1294806,-0.37820953,0.15402508,0.07502282,0.28113163,0.24387978,-0.28954378,0.1440132,-0.5230873,-0.0026628394,0.20250435,0.17024907,-0.07382918,0.123619825,-0.47044778,0.19381943,0.2658767,-0.0790281,-0.2933924,-0.040016513,0.618053,-0.04126566,-0.4422168,-0.2411733,-0.37604252,-0.025234744,0.42928356,0.28218606,-0.4424484,-0.06714114,0.14767745,-0.21897823,0.48645914,0.21516816,-0.33943677,-0.016544152,0.35300124,1.3500509,-0.47603709,-0.47633982,0.15012848,0.6639649,0.029420871,-0.15239397,-0.19785972,-0.34381187,0.0049117524,0.36028597,0.07631391,-0.27181163,0.42180106,-0.3361201,-0.16214146,0.66852,-0.23835288,0.13174032,0.44499213,-0.09143066,0.0012356676,-0.13764322,0.12927961,-0.055711403,0.115049034,-0.33919758,0.38838708,0.15052776,0.04091537,-0.1136465,-0.44588852,-0.22371002,-0.000488773,0.098822825,-0.3743201,-0.22569017,0.09849274,0.50010383,-0.2970558,-0.0052089337,0.56017774,-0.12997998,0.23907152,0.5448663,0.81190664,-0.25954923,0.30191496,-0.24794571,-0.22121593,-0.5476478,-0.35195273,-1.5868534,0.5925439,0.20872816,-0.39992267,0.022911593,-1.0908412,-0.052755307,-0.3713779,0.39514017,-0.039849848,0.19900317,0.1554079,-0.102013305,0.024863139,-0.5058202,-0.07578765,-0.08815829,-0.17063858,0.058122624,0.9298289,0.4098679,-0.24577002,-0.24850209,0.34137738,-0.34486723,0.14095068,0.45167583,0.5825906,0.040059917,-0.3582615,0.35234967,-0.41007257,-0.4500519,0.111068934,0.2182998,-0.060325257,-0.17694296,-0.31198758,-0.19431794,0.44352868,0.22824463,-0.2941857,0.045743246,0.27082896,-0.11432445,0.36871204,1.3986084,0.08548351,0.16929796,-0.1134618,0.04094617,0.109494954,-0.35788786,0.6896539,-0.14018728,-0.23231778,-0.20062068,0.12927802,-0.17329687,-0.042443804,-0.34484947,-0.57062155,0.31233615,-0.26955575,0.5911229,-0.34646207,-0.07551125,-0.05835906,0.061532877,-0.044079114,0.59025526,-0.1795487,0.1266192,0.0074898694,-0.3638312,-0.25886637,0.18639761,0.118908145,0.09668103,-0.19411306,0.024323478,-0.45568419,0.323652,0.15139768,-0.22878167,0.012289475,0.34822005,0.3399085,-0.14850113,0.18280154,-0.4005009,0.61153996,-0.17856622,0.08389843,0.12352607,0.43245247,-0.0235616,0.06155794,-0.654749,1.3894409,-0.10914585,-0.14445135,-0.5352164,-0.20523195,0.24517927,-0.3817907,0.12056912,0.3776345,0.158243,-0.37447572,0.2717783,0.9153328,0.12350393,0.050922688,-0.00088571385,-0.20021155,-0.19070353,0.5339015,0.52356577,-0.14356892,-0.4666979,0.3862377,-0.622384,0.5899342,-0.15311867,0.9063704,0.16782175,-0.12537849,0.08587067,0.37259483,0.26932698,2.2306058,-0.10616034,0.016138464,-0.91628563,0.4096293,0.2094648,0.03795008,0.0007420429,-0.2310675,-0.14651613,0.005970929,0.07501337,0.27842534,0.39699596,-0.05735918,-0.056530654,-0.43787056,0.39041334,-0.3555222,0.2743283,-0.09298085,0.09146119,-0.41013107,-0.22463523,0.8446893,-0.10130762,-0.37230963,-0.19946238,-0.050372068,0.51550865,-0.03628562,-0.36599517,0.559249,-0.48433027,-0.2782788,-0.47918943,0.045248266,0.5249892,-0.16870406,-0.04937099,-0.010630662,-0.29202235,0.15716928,-0.28089538,-0.06835487,0.45256323,-0.31345737,0.13546395,-0.04221297,-0.19030029,-0.16156091,0.041331157,0.15023592,0.32094523,0.16021693,-0.074873775,0.3864841,-0.161712,0.4650537,0.07470868,5.36525,0.1150804,-0.41980472,-0.0911078,0.1652153,-0.014134087,-0.13527256,-0.12080679,-0.13855252,-0.32284135,0.029365327,0.06748174,0.14481044,0.12240488,-0.5892255,0.03120039,-0.8444637,-0.2504289,0.11286994,-0.105146445,-0.07659121,-0.42676872,0.48230842,-0.31471354,0.005270345,0.041011,0.40835103,-0.50690335,-0.10377389,0.69609946,0.18073076,-0.00059389137,-0.12117425,-0.17200238,-0.1324711,-0.69335127,-0.09159745,0.3761409,-0.23118135,-0.05500138,0.51772183,-0.4037114,-0.30215073,0.06304804,-0.122205235,0.03083463,0.06398962,0.9530778,0.2751656,-0.28002763,0.06547006,-0.17893302,-0.07878922,0.0014360845,0.3488859,-0.08042189,0.1318881,-0.3044997,0.31314516,0.5569196,0.7136424,-0.698277,0.45150876,0.2387727,0.4081961,0.807038,-0.12160483,0.2827477,0.07145005,0.61632127]
\.


--
-- TOC entry 5305 (class 0 OID 51209)
-- Dependencies: 251
-- Data for Name: shelves; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.shelves (shelf_id, shelf_name, total_tiers, slots_per_tier, max_capacity_per_slot, layout, created_at, updated_at, is_deleted, status) FROM stdin;
2	B	4	5	4	{"1": {"01": [{"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}], "02": [], "03": [], "04": [], "05": []}, "2": {"01": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}], "02": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 2}]}, "3": {"01": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}], "02": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 3}]}, "4": {"01": [], "02": [], "03": [], "04": [], "05": []}}	2026-11-28 22:46:32.924715	2026-11-28 22:46:32.924715	t	t
1	A	3	5	4	{"1": {"01": [], "02": [], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}]}, "2": {"01": [], "02": [], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}]}, "3": {"01": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}], "02": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 4}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 6}]}}	2026-11-26 21:07:11.945903	2026-11-26 21:07:11.945903	t	t
3	C	4	5	4	{"1": {"01": [{"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}], "02": [{"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}, {"ticket_id": 11, "created_at": "2026-12-01 17:06:53", "variant_id": 2}], "03": [{"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "04": [{"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "05": [{"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}]}, "2": {"01": [{"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}], "02": [{"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}], "03": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "04": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}], "05": [{"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}, {"ticket_id": 3, "created_at": "2026-11-28 22:48:05", "variant_id": 5}]}, "3": {"01": [{"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 8, "created_at": "2026-12-01 16:17:29", "variant_id": 4}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "02": [{"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "03": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}, {"ticket_id": 9, "created_at": "2026-12-01 16:44:30", "variant_id": 7}], "04": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}], "05": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}]}, "4": {"01": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}], "02": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}], "03": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}], "04": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}], "05": [{"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}, {"ticket_id": 5, "created_at": "2026-11-28 23:06:29", "variant_id": 1}]}}	2026-11-28 22:46:48.404894	2026-11-28 22:46:48.404894	t	t
4	D	4	6	4	{"1": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "2": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "3": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}, "4": {"01": [], "02": [], "03": [], "04": [], "05": [], "06": []}}	2026-12-01 16:43:22.114497	2026-12-01 16:43:22.114497	t	t
\.


--
-- TOC entry 5308 (class 0 OID 51224)
-- Dependencies: 254
-- Data for Name: system_audit_logs; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.system_audit_logs (audit_id, user_id, action_type, table_name, target_id, old_data, new_data, created_at) FROM stdin;
1	118999	INSERT	products	1	\N	{"status": true, "created_at": "2026-11-26T21:07:33.190295", "created_by": 118999, "is_deleted": false, "product_id": 1, "category_id": 1, "product_name": "Nike Air Force 1", "product_image": "1795702053_master_6b083d252e77d.jpg", "image_embedding": null}	2026-11-26 21:07:33.190295
2	118999	UPDATE	products	1	{"status": true, "created_at": "2026-11-26T21:07:33.190295", "created_by": 118999, "is_deleted": false, "product_id": 1, "category_id": 1, "product_name": "Nike Air Force 1", "product_image": "1795702053_master_6b083d252e77d.jpg", "image_embedding": null}	{"status": true, "created_at": "2026-11-26T21:07:33.190295", "created_by": 118999, "is_deleted": false, "product_id": 1, "category_id": 1, "product_name": "Nike Air Force 1", "product_image": "1795702053_master_6b083d252e77d.jpg", "image_embedding": "[-0.32350117,0.15551573,-0.16278401,0.20277801,-0.1203551,-0.076072045,0.17781958,-0.3488571,0.0015504491,-0.45143694,-0.2506093,-0.4837121,0.0796521,0.4990356,-0.10509989,0.014563292,-0.35451818,0.36795703,-0.18747227,-0.43074548,0.24799651,0.29010066,-0.4910961,0.11014768,-0.34142146,-0.21004702,-0.5804106,-0.017754566,-0.43252712,-0.29496282,-0.4069665,-0.3440134,0.11898148,0.3731999,-0.26578474,-0.26250678,-0.3269424,-0.14772055,0.1848591,2.3248959,0.018400589,-0.17786676,0.052811947,0.31991786,-0.3838769,-0.052694395,0.17400111,-0.15479219,0.24888375,0.37211162,0.54776794,0.46329156,0.56138885,-0.25608793,-0.31473053,0.12942731,0.3206277,0.14854705,-0.1526601,0.12894315,0.23771787,-0.1651457,0.11538239,-0.56694007,-0.061903663,0.88145345,0.20003238,-0.01316601,0.23197336,-0.18508479,-0.058840327,0.62236744,0.2965914,0.48359752,-0.97885823,-0.42864522,0.5918609,0.062088363,-0.06944688,-0.49889985,-0.5267043,2.2160084,-0.1954597,0.166803,-0.20590231,0.14685383,-0.8740569,-0.1047474,-0.17605272,-0.16405797,-0.6093833,0.050128497,0.47287163,-0.3975576,0.04625014,-0.36917913,-0.15712625,-0.35356444,-0.32026637,0.556538,-0.7523316,-0.3498188,-0.19687673,0.12692145,0.09487145,-0.97005236,0.58568287,-0.36745027,0.3001136,0.43448028,-0.21501541,0.08736275,0.48558268,0.098863095,-0.04077316,-0.06467432,-0.31778038,-0.46217152,-0.66322744,0.44964698,-0.118466586,0.12769307,0.043381,0.12506306,0.061316866,-0.25239223,-0.5212083,-0.53247434,0.022820612,-0.15625194,-0.15954278,0.091187075,-0.49078622,-0.35165223,0.23174244,0.4556932,-0.10573259,0.27583542,0.03928647,0.2917175,-0.1951903,0.050692968,0.114954665,-0.3878468,-0.28851795,-0.1017166,0.44015843,-0.3614308,0.17383221,0.0073820353,0.40501922,-0.3555317,-0.016836967,-0.28937662,0.345025,0.10962593,-0.37044665,0.061871916,-0.121079616,-0.39163876,-0.90410274,0.17468172,-0.40986863,-0.00536263,0.45735016,0.5579566,-0.06527187,0.3502028,-0.36734644,-0.086446196,-0.03733299,-0.22187681,-0.1399186,0.7290305,0.14298844,0.14193992,-0.48600954,0.1942063,-0.31176203,0.22644019,-0.11155344,-0.058858544,0.06592816,0.42432737,-0.07455959,-0.4019248,0.03544183,0.14911208,0.1593241,0.45951432,-0.18404895,-0.109806806,0.4167057,0.23998725,0.14507656,0.08968194,0.32152858,-0.3535468,0.37232912,0.9657664,-0.5130298,-0.55544376,-0.124291085,0.03655617,0.23710449,-0.13310981,0.22233568,-0.30628,0.041789852,0.3286151,0.01967023,0.13340633,-0.08357802,-0.0021184273,-0.4055934,0.3580696,-0.41853884,-0.10340988,0.2832491,0.072105534,0.015366511,-0.22582138,0.43180954,-0.19070102,-0.05009254,-0.15935318,-0.3552734,0.051236913,0.20149136,0.05677026,-0.20537339,-0.13954212,0.13690948,-0.21720478,-0.70500135,0.3669036,0.24114683,0.31976178,-0.44064745,-0.2762873,0.5184436,-0.2020465,0.08937754,0.0003176611,0.016242687,0.093152896,0.33441353,-0.3356728,0.102986984,-0.1781222,-0.6580961,-0.9940793,1.022505,0.31374633,-0.50435364,0.083890185,-0.59464645,-0.24413365,-0.017137371,0.15104496,0.1956208,-0.016212652,-0.0028156769,0.043698397,-0.2611013,0.096549585,-0.17726378,-0.18238397,0.19203782,0.020614835,0.566312,0.3342003,-0.5644245,-0.26820365,-0.042189386,-0.6625428,0.252754,0.45339802,0.6296297,-0.17162386,-0.82237285,-0.19335485,-0.3070656,-0.4102481,-0.21659032,0.042015623,-0.18690997,-0.09051861,-0.279347,0.35815644,0.4338004,-0.35489428,-0.40654036,0.07840352,0.41178134,0.06146303,0.15629718,0.88426965,0.24283019,-0.038359083,-0.41379175,0.50592655,0.5040519,-0.2156176,0.45749435,-0.314028,0.13014232,-0.19613722,0.03982111,0.08972822,-0.24155134,-0.21382792,-0.72064924,0.03425574,-0.33697718,-0.009254068,-0.08264734,0.02061225,0.06808958,0.33322144,-0.02371384,0.6588063,0.0007353425,-0.056379117,-0.2058483,-0.14974588,-0.44699606,-0.2894416,-0.26975915,0.2357794,-0.022777034,0.28169325,-0.34090778,0.24757326,-0.018143917,0.004401434,0.09002735,0.31596142,0.62186736,0.2023515,0.00488146,-0.61622816,0.5361115,0.5202307,0.39344183,0.13078497,0.41870302,0.011188179,0.0023541823,-0.46868154,0.85261476,-0.27179036,-0.102416515,-0.7141329,-0.27315006,0.48809004,-0.2655706,0.0507304,0.2563064,-0.12261613,-0.35604915,-0.16317391,1.0096222,0.304681,-0.22020082,-0.31581753,-0.07009562,-0.3748408,0.0850334,0.6508953,-0.09369403,-0.08001598,0.12736347,-0.32591233,0.494378,-0.34239748,0.55485916,0.25762522,0.009034229,-0.26089883,0.27626133,-0.043330297,1.4654615,-0.3558276,0.15626751,-0.6351107,0.092395335,-0.21070755,0.09622061,-0.1469824,-0.5434681,-0.45587197,0.13815516,-0.17030774,0.22979319,0.5293136,0.092946425,-0.31161675,-0.48704648,0.38804498,0.03798885,0.16587526,-0.029157674,-0.0930168,-0.1308341,-0.28635147,0.5437018,0.13574259,-0.19786774,-0.11931022,-0.4916809,0.07603172,-0.35589153,-0.4268509,0.59199136,-0.46699056,-0.31955963,-0.4532469,-0.2892213,0.66563386,-0.21234761,-0.10678602,0.22100666,0.41989532,-0.18527845,-0.21568504,0.07583609,0.32768685,-0.047668613,0.009057984,0.06991862,-0.18042774,-0.45101726,0.33852276,0.17053446,-0.3020278,-0.14783084,-0.03970071,0.30103666,-0.20914185,0.022762991,0.10065334,5.7437453,-0.21550226,-0.45955855,0.54552287,-0.2967361,0.20350212,-0.005374722,-0.4419684,-0.2804608,-0.6944805,0.13305439,0.04756913,0.3277376,0.24317478,-0.29977039,-0.29237524,-0.61200935,-0.42103323,-0.004723617,-0.4770537,-0.45802402,-0.41668543,0.28220046,-0.47168145,0.1552864,0.3159938,0.1755143,-0.29473013,-0.059435107,0.08446428,0.42754486,-0.1111176,-0.042119466,-0.78528374,0.32646036,-0.34925243,0.09137547,0.29461467,-0.079355635,-0.12800059,0.052506626,0.023542594,-0.18624786,-0.0077968165,0.09064689,-0.279839,0.04644846,0.17657354,0.06691005,-0.09030567,0.06639358,-0.21964765,-0.6693223,0.39186373,0.12601918,0.23487613,0.09589698,-0.3246973,0.29166815,0.30280355,0.6010594,-0.46762586,0.35575625,0.5438373,0.1625107,1.2073822,0.18518424,0.10056936,0.20992541,0.53317815]"}	2026-11-26 21:07:33.190295
3	118999	INSERT	product_variants	1	\N	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 0}	2026-11-26 21:07:42.021326
4	118999	INSERT	tickets	1	\N	{"status": "PENDING", "is_diff": false, "staff_id": 333011, "ticket_id": 1, "batch_code": "LH01", "created_at": "2026-11-26T21:07:58.950475", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261126-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-26 21:07:58.950475
5	118999	INSERT	ticket_details	1	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 1, "ticket_id": 1, "created_at": "2026-11-26T21:07:58.950475", "variant_id": 1, "processed_qty": 0}	2026-11-26 21:07:58.950475
6	333011	UPDATE	tickets	1	{"status": "PENDING", "is_diff": false, "staff_id": 333011, "ticket_id": 1, "batch_code": "LH01", "created_at": "2026-11-26T21:07:58.950475", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261126-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 333011, "ticket_id": 1, "batch_code": "LH01", "created_at": "2026-11-26T21:07:58.950475", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261126-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-26 21:08:43.090008
7	333011	UPDATE	ticket_details	1	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 1, "ticket_id": 1, "created_at": "2026-11-26T21:07:58.950475", "variant_id": 1, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=1&vid=1", "quantity": 10, "detail_id": 1, "ticket_id": 1, "created_at": "2026-11-26T21:07:58.950475", "variant_id": 1, "processed_qty": 10}	2026-11-26 21:08:56.651485
8	333011	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 10, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 0}	2026-11-26 21:08:59.692156
9	333011	UPDATE	tickets	1	{"status": "PROCESSING", "is_diff": false, "staff_id": 333011, "ticket_id": 1, "batch_code": "LH01", "created_at": "2026-11-26T21:07:58.950475", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261126-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 333011, "ticket_id": 1, "batch_code": "LH01", "created_at": "2026-11-26T21:07:58.950475", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261126-0001", "ticket_type": "IMPORT", "completed_at": "2026-11-26T21:08:59.692156"}	2026-11-26 21:08:59.692156
10	138222	INSERT	tickets	2	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:33:09.051541
11	138222	INSERT	ticket_details	2	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 1, "detail_id": 2, "ticket_id": 2, "created_at": "2026-11-28T22:33:09.051541", "variant_id": 1, "processed_qty": 0}	2026-11-28 22:33:09.051541
12	138222	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 10, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 10, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	2026-11-28 22:33:09.051541
13	127837	UPDATE	tickets	2	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:33:13.66322
14	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:34:15.723068
15	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:34:17.481148
16	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:37:03.755911
17	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:37:05.363715
18	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:37:08.652649
19	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:37:11.64097
20	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:37:38.567927
21	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:38:18.947132
22	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:39:21.052123
23	138222	INSERT	product_variants	2	\N	{"sku": "NI-NAF1-WHI-42", "size": "42", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:07.186249", "is_deleted": false, "product_id": 1, "variant_id": 2, "reserved_stock": 0}	2026-11-28 22:41:07.186249
24	138222	INSERT	products	2	\N	{"status": true, "created_at": "2026-11-28T22:41:18.117257", "created_by": 138222, "is_deleted": false, "product_id": 2, "category_id": 1, "product_name": "Nike Blazer Phantom Low", "product_image": "1795880478_master_6b0af61e1ca3f.jpg", "image_embedding": null}	2026-11-28 22:41:18.117257
25	138222	UPDATE	products	2	{"status": true, "created_at": "2026-11-28T22:41:18.117257", "created_by": 138222, "is_deleted": false, "product_id": 2, "category_id": 1, "product_name": "Nike Blazer Phantom Low", "product_image": "1795880478_master_6b0af61e1ca3f.jpg", "image_embedding": null}	{"status": true, "created_at": "2026-11-28T22:41:18.117257", "created_by": 138222, "is_deleted": false, "product_id": 2, "category_id": 1, "product_name": "Nike Blazer Phantom Low", "product_image": "1795880478_master_6b0af61e1ca3f.jpg", "image_embedding": "[-0.03054114,-0.22781986,0.14519154,0.44294384,-0.14434762,0.13010882,0.14574006,-0.1564379,0.28706014,-0.32669088,-0.43667957,-0.1614964,0.34614277,0.11550732,0.048940934,0.14300364,-0.061762966,0.19286829,0.23822565,-0.10730755,0.35143423,0.25855833,-0.1753179,0.09812698,-0.1780416,-0.0029024421,-0.491108,0.18404016,-0.34529376,-0.43511286,-0.44693798,0.007758569,-0.08358883,0.23537984,-0.59067816,-0.3217868,-0.33409342,-0.18549366,-0.015977763,2.2381203,0.28741425,-0.11608831,-0.17127095,0.042850547,-0.55735826,-0.09791587,0.025911968,-0.35194707,0.33558303,0.011971064,-0.096062094,0.20174894,0.35479793,-0.30249074,-0.11783546,0.27710682,0.36032173,0.19629799,-0.2952506,-0.023035565,0.5803843,-0.37538728,0.43336052,-0.4602979,-0.22714178,0.87194264,0.19677667,-0.017993396,-0.044129267,-0.19506305,-0.024882171,0.7334442,0.05001144,0.52461874,-0.9150344,-0.24550352,0.8072559,-0.011641661,-0.10429603,-0.14186773,-0.5237249,2.1070719,-0.3551727,0.063090004,0.23726043,-0.1447265,-0.76385874,-0.14348105,-0.25476798,-0.33617532,-0.20056124,0.15036626,0.44929576,-0.3491019,0.12994274,-0.35237873,-0.007475119,-0.23307742,-0.47293922,0.39185423,-0.46214148,-0.12958215,-0.10771048,0.4379929,0.42923594,-0.7482703,0.7611978,-0.46006408,0.0017088577,0.4952522,-0.24024045,0.118796475,0.37401858,-0.2890172,-0.05576135,-0.04051808,-0.623118,-0.16136798,-0.46306434,0.22043628,0.24884164,-0.16506751,0.06718671,0.58133256,0.15277167,0.13008508,-0.5533241,-0.8020611,0.3162875,-0.24083722,-0.040539738,0.20968784,-0.5384298,-0.15474415,0.07030555,0.09530589,-0.068892874,0.39180097,-0.20050567,-0.024477126,-0.24904217,-0.015292719,0.031074027,-0.22819255,-0.7917586,-0.16196898,0.43721294,-0.19102451,0.0407242,0.23419943,0.31114787,-0.14868785,-0.034688227,-0.46831626,0.6570977,0.08132825,-0.3724689,0.0242197,-0.148068,-0.60955626,-0.6062816,0.21927637,-0.10548049,-0.05597416,0.50200534,0.5620136,0.2374809,0.24424721,-0.10583207,0.10244578,-0.2479259,-0.104991585,-0.06425713,0.6247585,0.6478362,-0.10291611,-0.70746166,0.00538736,-0.6983251,0.18381926,-0.18197206,-0.15412243,0.097714216,0.35023612,-0.22560047,-0.38145402,0.008629599,0.12726136,0.33425257,0.456057,-0.06358427,0.15603542,0.52754897,0.04707938,0.55467546,-0.18241741,0.16703607,-0.3106791,-0.02423383,0.80694765,-0.47606915,-0.13621578,-0.19975284,0.1130834,0.18373819,-0.17942542,0.20874453,-0.5585922,0.097590506,0.3829639,0.4341691,0.19050555,0.21081485,0.14419805,-0.47326395,0.25279018,-0.06399102,-0.19229871,0.3507918,0.14999112,-0.13108535,-0.19791739,0.21033488,0.09282515,-0.15188667,-0.19334242,-0.16768292,0.16131824,0.11576535,-0.14615048,-0.011263099,-0.1413103,0.03269971,-0.19534336,-0.5086829,0.14373037,0.35642648,0.5903655,-0.5115652,-0.08746479,0.6363525,-0.16403362,0.077555284,0.09650025,-0.5019312,0.06252347,0.06330916,-0.5348588,0.19099517,-0.04746445,-0.4025642,-1.5832038,0.9728058,0.16053191,-0.51683974,0.14429568,-1.020898,-0.2604374,-0.32804608,0.2568764,-0.15956452,0.38474104,0.17419635,-0.05309952,-0.14713976,-0.05953903,-0.14972512,-0.40967956,0.026782105,-0.2788365,0.36099127,0.34109053,-0.24444507,-0.40951535,0.044581596,-0.47287545,0.072039686,0.52229315,0.56607014,-0.10392418,-0.44276655,0.007530099,-0.51810956,-0.2206694,0.15855262,0.36861145,-0.20329943,-0.54415506,-0.3517437,0.10329289,0.6006384,-0.4271793,-0.34545714,0.2488312,0.1578821,-0.06508234,-0.27862582,1.4885869,0.00034542382,-0.012067996,-0.3966202,0.11700202,0.6713613,-0.2216272,0.16893494,-0.28666815,0.25262934,-0.05530572,-0.34394863,-0.08128405,-0.06557629,-0.33818945,-0.28716174,0.24945119,0.11714139,0.041053854,0.14893544,-0.04562959,0.3137368,0.53571653,-0.047756065,0.40336433,-0.33220613,0.029184883,-0.14601266,-0.24583015,-0.6291389,-0.10936193,-0.090744935,0.05305233,-0.18403243,0.22832233,-0.35764062,0.4909158,0.2178576,-0.22841243,-0.087287135,0.4311157,0.32467598,0.21545702,0.11616553,-0.49496767,0.061584875,0.5368238,0.220794,0.20478651,0.60204786,0.25493443,0.15272948,-0.5706544,0.68901706,0.22405417,-0.21752635,-0.3246649,0.099874824,0.12330632,-0.034934696,-0.27623096,0.7722527,-0.2771098,-0.3730324,-0.23299243,0.9310835,-0.018166523,-0.30375862,0.16584226,-0.08854517,-0.050702423,0.021367485,0.64234996,-0.24762408,-0.042064898,0.067029804,-0.058576643,0.35574153,-0.43894023,0.54998857,-0.009465061,-0.1849606,-0.07450723,0.37736273,0.05908391,2.2946174,-0.2923868,0.069238134,-0.72583437,0.29459614,0.04706547,0.22086063,-0.25438055,-0.607907,-0.46834543,0.21770558,0.38125125,0.060138293,0.13324733,-0.092641816,-0.2787345,-0.25245172,0.24366292,0.2109863,0.1294221,0.13917601,-0.20480762,-0.28228843,-0.45936465,0.66612995,0.19247273,-0.20192252,0.0005409941,-0.26403448,0.4764393,-0.1619182,-0.4898661,0.5916407,-0.26576084,-0.29841155,-0.59415615,-0.09891355,0.5189744,0.07503787,-0.072504975,0.23930633,0.10527879,-0.39399913,-0.12850101,-0.18925351,0.33042133,-0.1269609,0.32248402,0.1025269,-0.056429483,-0.4388643,0.18040289,-0.21611786,-0.23257835,-0.17772101,0.05315272,0.33544528,-0.39899045,-0.18528126,0.16749422,5.6551266,0.060148828,-0.4889716,0.30581805,-0.10065884,0.028764728,-0.23787719,-0.65097195,-0.41563743,-0.57100725,0.17783687,-0.116818234,0.3707905,-0.0688457,-0.422953,-0.11201581,-0.5528292,-0.45634758,0.2848377,-0.43486124,-0.28006145,-0.5626631,0.45456052,-0.40685976,0.3060642,-0.0781427,0.22493857,-0.30628538,0.27323556,-0.08572262,0.50293076,-0.2087561,0.32237428,-0.5091981,-0.08957462,-0.19055781,0.075464025,0.11418621,0.06993169,-0.17868845,-0.13426918,-0.13583171,-0.2009212,0.24069837,0.0016143443,-0.084977254,0.103778504,0.42310545,0.033640727,-0.48703974,0.0934374,-0.2835296,-0.5283646,0.41081038,0.062074028,-0.30527857,0.1209573,-0.050655577,0.27736545,-0.23759995,0.3725205,-0.43647048,0.5365476,0.2201305,0.3039369,1.1987133,0.16187611,0.31060773,0.02278719,0.5603403]"}	2026-11-28 22:41:18.117257
26	138222	INSERT	product_variants	3	\N	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 0}	2026-11-28 22:41:29.655118
27	138222	INSERT	products	3	\N	{"status": true, "created_at": "2026-11-28T22:41:47.46985", "created_by": 138222, "is_deleted": false, "product_id": 3, "category_id": 2, "product_name": "Samba OG", "product_image": "1795880507_master_6b0af63b72b79.jpg", "image_embedding": null}	2026-11-28 22:41:47.46985
28	138222	UPDATE	products	3	{"status": true, "created_at": "2026-11-28T22:41:47.46985", "created_by": 138222, "is_deleted": false, "product_id": 3, "category_id": 2, "product_name": "Samba OG", "product_image": "1795880507_master_6b0af63b72b79.jpg", "image_embedding": null}	{"status": true, "created_at": "2026-11-28T22:41:47.46985", "created_by": 138222, "is_deleted": false, "product_id": 3, "category_id": 2, "product_name": "Samba OG", "product_image": "1795880507_master_6b0af63b72b79.jpg", "image_embedding": "[-0.25232595,0.025416587,0.22237277,-0.002505578,-0.019409256,0.14425576,0.06270438,-0.3501664,0.0818409,-0.22480759,-0.3842945,-0.1696999,0.18885288,-0.0088521615,-0.016452827,0.05205816,0.41175416,0.25089806,-0.39672902,-0.4759434,0.40610972,0.37876847,0.0061384905,0.50647247,-0.5020858,-0.36732304,-0.5151251,0.26214784,-0.29438743,-0.3326814,-0.26228392,-0.0017109849,0.005030105,0.4292507,-0.62983316,0.3303343,-0.12447368,-0.1712056,-0.28487867,2.685022,0.008882921,-0.053140216,0.024103517,-0.13552706,-0.5739921,-0.100818455,0.11056236,-0.3282944,0.13354018,0.60467714,0.11089529,0.4150475,0.04721047,0.25390977,-0.10110167,0.1376543,0.23841748,0.50505805,-0.24402103,0.20128788,0.23266797,-0.4341053,0.2164394,-0.25694466,0.37046957,1.0666265,0.07786041,0.25220236,0.19716233,0.062763624,0.21981327,0.5908965,0.22587013,0.7444995,-0.21403904,-0.4866386,0.27682805,0.1474982,0.19138679,-0.3207958,-0.43093562,1.579285,-0.4174749,0.3159448,0.1846998,0.014534725,-0.8034678,0.18236193,0.13388646,0.048267156,0.021144988,-0.033903584,0.6924588,-0.46764308,0.0066124685,-0.24031942,-0.08453904,-0.38778627,-0.4096042,0.31358045,-0.66707075,0.027675055,0.021429846,0.90162206,0.1791952,-0.7940176,0.6874026,-0.02455239,-0.073450595,0.49804193,-0.5038918,0.029606216,0.31267142,-0.55219257,-0.2731076,-0.010319024,-0.17859684,0.066382825,-0.14999448,0.350428,0.37908733,-0.166989,-0.21808043,0.017698064,-0.2619264,-0.2111444,-0.19869044,-0.6291051,0.004275934,-0.43356308,0.11568631,0.40227705,-0.26860926,0.12752019,0.31783494,0.16340542,-0.21169397,0.33483547,-0.042119984,-0.24592242,0.06498613,0.074079774,0.2547578,0.02777497,-0.36264852,0.36250484,-0.08499165,-0.24567749,0.18351448,0.46030456,0.64198875,-0.06505413,0.28963733,-0.25273845,0.4225867,0.3310755,-0.22663131,-0.24602821,0.20680776,-0.13667291,-0.7492967,0.14658006,0.36069155,0.49066246,0.47067973,0.13300902,0.60751,0.4781987,-0.62618697,-0.09120473,-0.18669163,-0.6743852,-0.2607707,-0.019770797,0.17119065,-0.018680884,-0.5608455,-0.044843204,-0.6711024,-0.23695916,-0.19603086,-0.28583184,0.18668555,0.3414834,-0.46021602,-0.21742149,-0.39261317,-0.015147347,0.23273942,0.03202363,-0.21418722,-0.20131977,0.55594385,0.23166125,0.21210568,0.07887543,0.10728511,-0.030413855,0.3008847,0.58644855,-0.65807986,-0.24857709,0.20097184,0.15900254,0.19546284,-0.17503248,-0.20606254,-0.092877984,-0.0358002,0.85493296,0.019889707,0.12718895,0.30252895,0.1966764,-0.23624538,0.08290219,0.077584945,-0.13721174,-0.011699524,-0.0029248535,-0.2644766,-0.000911233,-0.05686729,-0.020971887,-0.13350499,-0.14969026,-0.16305572,0.11411356,0.21474496,-0.054646414,0.21740603,0.38949606,-0.3189357,-0.02886496,-0.4817385,0.18239066,0.28363937,0.07364702,-0.5539236,-0.22641739,0.8510432,-0.25167426,0.27389702,0.3380009,-0.88418144,-0.31410044,0.29442692,-0.25834298,0.16268562,-0.29907268,-0.26511106,-1.7085365,0.68960655,-0.08461455,-0.13230923,-0.014952325,-0.97172374,0.1365914,-0.51419157,0.16047348,-0.6872835,0.15013331,0.27893084,-0.085473984,0.07684593,-0.34017077,-0.13508153,-0.3580745,-0.22674097,-0.042614326,0.7942176,0.37428176,0.0711036,-0.34963864,0.19920777,-0.4853372,0.4527917,0.07838344,0.26107478,-0.0052595884,-0.39712125,0.3703111,-0.38228732,0.11257809,0.019918945,0.3391473,-0.37716573,-0.20806307,-0.18561456,0.2396383,0.4864019,0.0814066,-0.3829672,0.26706964,0.25527304,-0.42632368,-0.18759882,1.5874431,0.064353384,-0.12085026,0.069772735,0.0064924965,0.72502625,-0.0866099,0.3921464,-0.05319257,0.13207667,-0.4126508,0.10135857,0.18197717,-0.2550374,-0.30305588,-0.66159433,0.36726046,-0.17267877,0.5194427,-0.20489053,0.058656346,0.109876804,0.39247677,0.059318334,0.3640129,0.5245253,0.4874552,0.06377922,-0.23898783,-0.77099335,-0.13121481,0.117043614,0.38336927,-0.013777342,0.22723638,-0.43088213,0.24489926,0.04693463,-0.39923352,-0.07359321,0.3643678,0.061378364,0.40435067,0.2626985,-0.41587332,0.07305572,0.65729034,0.0066028833,-0.06751804,0.23914324,0.119677074,0.15344977,-0.40370527,1.3865087,-0.0682369,-0.20110396,-0.38019305,0.22241479,0.40372407,-0.38237992,-0.10768845,0.6591905,-0.040690664,-0.28508988,-0.022370212,0.9836503,0.3049455,-0.3365206,0.23144741,-0.5206196,-0.18691027,0.28529638,1.0487561,-0.41307542,-0.4944453,0.07780054,-0.3429435,0.77505565,-0.67283666,0.33955938,0.12837626,-0.041779533,0.22988923,0.48643586,-0.111063585,1.355462,-0.28348476,-0.12694633,-0.4464999,0.32452554,-0.27167207,0.4456168,0.05017634,-0.53404206,-0.08774075,0.17476276,0.06612836,0.32372943,0.42192662,0.22079943,0.053968932,-0.4109884,0.22829117,-0.11739592,0.3084533,0.43793163,0.07238188,-0.52065754,-0.10744939,0.550602,-0.13091366,-0.10095698,-0.5809459,-0.2597427,0.4315925,-0.19124593,-0.44533032,0.017980501,-0.36249933,-0.2652297,-0.5423823,-0.17282158,0.5252641,0.15437107,-0.23227796,0.32462975,0.1308923,0.06047226,-0.16649595,-0.25905243,0.12398259,0.117015034,0.11116839,0.27312914,-0.20936452,-0.5487994,-0.043802552,0.18072286,-0.070107624,-0.25764948,-0.039619356,0.48846585,-0.24042614,0.097956195,0.38290662,5.8536754,0.5209252,-0.69220954,0.22017579,0.047534186,0.25649017,-0.31267065,-0.29360342,-0.39836562,-0.56921947,0.20048231,0.043285675,0.08332388,-0.014993943,-0.40227756,0.3329124,-0.16649017,-0.61277854,-0.22217847,-0.582953,-0.020764781,-0.084941,0.14865121,-0.085028686,0.2506967,-0.070121124,0.43260774,0.033064723,0.2828578,-0.09772645,0.35647827,-0.18532898,-0.05001482,-0.5768012,0.22068316,-0.4032442,-0.03226365,0.019634752,-0.35361594,-0.37364256,-0.08697379,-0.15794568,-0.07830277,0.2714569,-0.30590767,0.074389026,-0.04200764,0.2280723,-0.111849666,0.19147637,0.23447229,-0.2503182,-0.25244695,-0.108409435,-0.09459311,-0.04209818,0.10358753,-0.26968184,-0.008215936,0.07232352,0.45888716,-0.78904784,0.20351133,0.35068098,0.18066806,1.0207156,0.15007348,0.16472489,0.09193118,0.2676692]"}	2026-11-28 22:41:47.46985
29	138222	INSERT	product_variants	4	\N	{"sku": "AD-SO-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:54.784002", "is_deleted": false, "product_id": 3, "variant_id": 4, "reserved_stock": 0}	2026-11-28 22:41:54.784002
30	138222	INSERT	products	4	\N	{"status": true, "created_at": "2026-11-28T22:42:40.219938", "created_by": 138222, "is_deleted": false, "product_id": 4, "category_id": 2, "product_name": "Adidas Superstar Vintage", "product_image": "1795880560_master_6b0af67035b47.jpg", "image_embedding": null}	2026-11-28 22:42:40.219938
31	138222	UPDATE	products	4	{"status": true, "created_at": "2026-11-28T22:42:40.219938", "created_by": 138222, "is_deleted": false, "product_id": 4, "category_id": 2, "product_name": "Adidas Superstar Vintage", "product_image": "1795880560_master_6b0af67035b47.jpg", "image_embedding": null}	{"status": true, "created_at": "2026-11-28T22:42:40.219938", "created_by": 138222, "is_deleted": false, "product_id": 4, "category_id": 2, "product_name": "Adidas Superstar Vintage", "product_image": "1795880560_master_6b0af67035b47.jpg", "image_embedding": "[0.25611052,-0.12936136,0.126101,0.08802058,0.16509828,-0.0025142543,-0.005002618,0.10646744,0.23790403,-0.13870959,-0.15916197,-0.3145535,0.026314711,0.21419145,-0.10855836,0.2914163,-0.11248194,0.16036162,-0.1632612,-0.49622047,0.5211382,0.14983205,0.10921158,0.3281468,-0.27183273,-0.53180635,-0.18105876,0.17655014,0.0019391337,-0.46526715,-0.28433427,-0.24174723,0.09751837,0.33210725,-0.79162943,0.27909535,0.039235715,-0.2589184,-0.19271447,2.5005991,-0.14839996,-0.2979921,-0.018470807,0.13608634,-0.52772063,-0.0032062475,0.12326428,-0.24247368,0.26770815,0.3598644,0.16809513,0.66119516,-0.25002676,0.44852367,-0.27950555,0.046870306,0.27647424,0.4295641,-0.13300787,-0.027029091,0.048947897,-0.18211597,0.17484552,-0.3400866,0.0642456,0.5824271,-0.10260656,0.088256225,0.2426461,0.07886566,0.1149652,0.7378586,0.35849655,0.84646887,-0.70829487,0.007872034,0.54048795,0.03971748,0.31631583,-0.422269,-0.14207642,1.4602282,-0.45741427,0.18965775,0.0921477,0.13281405,-0.4494503,0.07665059,0.10189175,-0.108095005,-0.008738942,-0.29097,0.59516525,-0.4299651,-0.12839527,-0.1589285,0.13288511,-0.39496776,-0.41339028,0.34382746,-0.59048176,0.16453886,-0.09054138,0.8410707,0.30239293,-0.7109455,0.456814,-0.08597586,0.13971102,0.43968546,-0.30711487,0.0058665816,0.26278564,-0.3422147,-0.22435994,0.045537625,-0.21292475,-0.12597282,-0.3649811,0.23641859,0.1675974,0.031199139,0.020658618,0.53533757,0.1725915,0.06460558,-0.08897826,-0.882866,-0.19443405,-0.05962805,0.09951624,0.15536027,-0.4910675,0.20135786,0.18795091,-0.02479495,-0.24613068,0.26107407,-0.2957811,-0.116067015,0.2505019,0.1477188,0.1419816,-0.13495561,0.04637354,0.15447229,0.20793657,-0.58115005,-0.013859954,0.7200885,0.7221773,-0.34430242,0.3658773,-0.16294503,0.23725736,0.52283674,-0.5274489,0.007548973,0.17183106,-0.13719386,-0.75739187,0.19377579,0.13219649,0.16175932,0.38399714,0.08245643,0.19384444,0.48424813,-0.4035985,0.07657592,-0.0035436002,-0.32194632,-0.22369741,0.10878111,0.056069724,-0.044026997,-0.61673236,0.038333118,-0.088014826,0.43710357,-0.17913796,-0.113373436,0.26977068,0.17987983,-0.43908417,-0.27688172,-0.29233086,-0.19422881,-0.11813213,0.4822156,-0.42344198,-0.19859865,0.25018916,-0.023958512,0.3012197,0.13797018,-0.10535169,0.1044216,0.17818396,0.88892347,-0.6786,-0.2458511,-0.02924887,0.17551008,-0.0363644,-0.15790017,-0.17512748,-0.2493535,0.063438125,0.7453034,0.15663584,0.13900612,0.20662975,0.13158107,-0.12016784,0.076936595,-0.008937389,-0.273303,0.058452822,-0.006126345,-0.33177534,0.12553877,-0.095780894,-0.26337206,0.025444595,-0.21991584,0.015527348,-0.14124005,0.33422154,-0.10643036,-0.03150044,0.018016461,-0.11690979,-0.018289693,-0.42954844,0.036021218,0.24473423,0.31083623,-0.6042037,-0.18503554,0.6466425,-0.2628046,0.098307334,0.22378999,-0.33887672,-0.33415937,0.20751134,-0.31950694,0.1651238,-0.35597923,-0.28658217,-1.8160493,0.80472535,0.24988444,-0.31654602,-0.34120056,-0.9686104,0.5420289,-0.30329525,-0.19913018,-0.46595964,-0.10017769,0.35110253,-0.17133628,0.07936014,-0.19287634,-0.3445886,-0.03716813,0.11547361,-0.06271371,0.8632605,0.56706667,0.30289835,-0.4750543,0.0412305,-0.36625183,0.69407946,0.11857172,0.09724284,-0.22338247,-0.698138,0.22334558,-0.47149438,0.09226529,0.10008456,0.41995832,-0.41449085,-0.35155782,-0.28261626,0.13233745,0.45506844,0.1653316,0.01389038,-0.041735105,0.14576901,-0.16489625,-0.072790444,1.7524596,-0.07664825,0.11431274,-0.20323786,0.10870986,0.80820423,0.0914249,0.17788067,0.04691951,0.10980545,-0.18882874,0.0038619079,0.25441462,-0.23909813,-0.25331342,-0.4331157,0.08889553,-0.14273417,0.32719952,-0.24712731,0.29265,0.16258708,0.29449186,0.018564183,0.41419443,0.22735378,0.30768344,0.23660164,-0.16062012,-0.37377623,-0.048409335,0.019951552,0.44921654,0.12385597,0.14325875,-0.55908483,0.25422218,0.012038998,-0.3280014,0.02984336,0.3168839,0.31423363,0.2011707,0.2557605,-0.35359225,0.3283485,0.4786597,0.1880171,-0.12754616,0.35187724,-0.1289818,0.08556369,-0.6195714,1.001406,-0.0064660627,-0.062430657,0.01400194,0.26049855,0.40095726,-0.069225475,-0.3474608,0.35361677,0.08327486,-0.5817526,-0.14121664,0.96043974,0.16735911,-0.15454243,0.21016596,-0.49716514,-0.18689686,0.38230205,0.8354694,-0.29513198,-0.6175499,0.13643464,-0.41207403,0.78942823,-0.61953574,1.302178,0.2800694,-0.0050924607,0.12985355,0.15556094,-0.1798423,2.0114107,-0.07389624,-0.36708036,-0.63143605,-0.119243905,-0.05584512,0.31259835,-0.07852932,-0.28789487,-0.11908397,0.028620588,-0.037402317,0.061831333,0.42089784,0.13716002,0.117120504,-0.5117192,0.42603952,-0.15593748,0.2030171,0.35373363,0.04448005,-0.520242,-0.27871263,0.7328519,-0.21413061,0.38696077,-0.5098834,-0.063335076,0.82417727,-0.015223935,-0.14176103,0.101900294,-0.45302042,-0.17869496,-0.6259157,-0.25391138,0.5960661,0.06767822,0.101815514,0.3861768,0.08046283,-0.10298396,-0.10950797,-0.006928433,0.17476076,0.1366361,0.15270668,0.4107464,-0.14204574,-0.2177826,0.019819556,0.1962759,0.14275661,-0.138792,0.3602007,0.36663634,0.00146061,0.10796268,0.29883587,6.3532114,0.42565817,-0.5192653,0.41354302,0.26809317,0.21377122,-0.22099322,-0.36262676,-0.2616064,-0.44526672,-0.09524722,0.09999428,-0.17132981,0.0035232678,-0.41380003,0.16742349,-0.37090778,-0.25772813,0.03964949,-0.43125743,-0.14699633,-0.18651266,0.4746766,-0.23204264,0.13801707,0.13222557,0.060049485,-0.0054736733,-0.027775235,-0.05199802,0.34856048,-0.16911346,-0.44346374,-0.695132,0.09866133,-0.37937793,0.10919088,-0.04579401,-0.01549349,-0.4056194,-0.1322432,0.035115115,-0.09972104,0.16593075,-0.054139722,0.28135762,-0.04643585,0.29840654,-0.1667889,0.0059092212,0.21886618,-0.059960097,-0.5188207,0.27672145,0.03552448,-0.37194327,0.15110837,-0.29755,-0.042525,-0.049165398,0.6528004,-0.904857,0.2286553,0.7105243,0.026558898,0.7445464,-0.064957194,0.3235973,0.09563738,0.14979915]"}	2026-11-28 22:42:40.219938
32	138222	INSERT	products	5	\N	{"status": true, "created_at": "2026-11-28T22:42:58.18096", "created_by": 138222, "is_deleted": false, "product_id": 5, "category_id": 4, "product_name": "VANS OLD SKOOL CLASSIC", "product_image": "1795880578_master_6b0af6822c324.jpg", "image_embedding": null}	2026-11-28 22:42:58.18096
33	138222	UPDATE	products	5	{"status": true, "created_at": "2026-11-28T22:42:58.18096", "created_by": 138222, "is_deleted": false, "product_id": 5, "category_id": 4, "product_name": "VANS OLD SKOOL CLASSIC", "product_image": "1795880578_master_6b0af6822c324.jpg", "image_embedding": null}	{"status": true, "created_at": "2026-11-28T22:42:58.18096", "created_by": 138222, "is_deleted": false, "product_id": 5, "category_id": 4, "product_name": "VANS OLD SKOOL CLASSIC", "product_image": "1795880578_master_6b0af6822c324.jpg", "image_embedding": "[-0.25104085,0.005492065,-0.25372848,-0.023992494,0.015192905,-0.111885235,-0.0038981866,-0.16552025,0.21974249,-0.25787482,-0.5192024,-0.5275298,0.26334202,0.07345784,-0.32729813,0.41630912,-0.22748104,0.076965064,-0.32052186,-0.55381846,0.46653092,-0.33882594,-0.36712664,0.22411859,-0.36139503,-0.28358316,-0.118935704,-0.18230242,-0.52918017,-0.28760475,-0.25812736,-0.006819088,-0.13407792,0.3108835,-0.7461954,-0.22648448,0.1144168,-0.15681899,0.14967722,1.8449901,0.1158126,-0.5109485,0.015330451,0.23516835,-0.85841125,-0.14979474,0.014176551,-0.033599913,0.06270212,0.05311109,-0.020667473,0.30416816,0.27254087,0.30919823,-0.037079044,-0.08984186,0.17663018,0.2296414,-0.10546697,0.078903794,0.3056622,0.01827002,0.24841118,-0.14262435,-0.007750867,0.36369085,-0.22963528,0.18989074,0.049241178,0.037684016,-0.082192585,0.81699693,0.43013918,0.3303549,-1.0617905,-0.12928689,0.66725624,0.014847942,0.1302869,-0.32255304,0.26610523,2.4070714,-0.2582167,-0.13129227,-0.18208343,-0.06604764,-0.3492991,0.034590237,-0.09210667,0.019532071,-0.18966326,0.1238135,0.4052903,-0.424362,0.049101382,-0.4284528,-0.14784537,-0.6335595,-0.2274872,0.24551399,-0.69057196,0.09238907,-0.4842259,0.7299491,0.11098422,-0.6110192,0.65376365,-0.12192264,-0.07403171,-0.15412137,-0.49233258,0.1433128,0.36356705,-0.2217812,-0.110539004,0.08332479,-0.097595595,-0.17256752,-0.58983237,0.5638873,0.06414294,-0.25959712,-0.12610924,0.31163856,-0.02551435,0.05150674,0.117362335,-0.8485265,-0.18177813,0.00769116,-0.18831065,0.19799307,-0.4926001,-0.04769589,0.085990764,0.27629718,0.06799771,-0.06369437,-0.33035216,0.419951,-0.3485495,0.30563107,-0.09922206,-0.26787558,-0.6652148,0.104903534,0.23754007,-0.40629548,0.04581169,0.16505516,0.369339,-0.4211536,-0.0030121654,-0.09243435,0.2810226,0.43478334,-0.53320915,0.09720941,-0.4094182,-0.02412581,-0.29274276,-0.124327555,0.1294806,-0.37820953,0.15402508,0.07502282,0.28113163,0.24387978,-0.28954378,0.1440132,-0.5230873,-0.0026628394,0.20250435,0.17024907,-0.07382918,0.123619825,-0.47044778,0.19381943,0.2658767,-0.0790281,-0.2933924,-0.040016513,0.618053,-0.04126566,-0.4422168,-0.2411733,-0.37604252,-0.025234744,0.42928356,0.28218606,-0.4424484,-0.06714114,0.14767745,-0.21897823,0.48645914,0.21516816,-0.33943677,-0.016544152,0.35300124,1.3500509,-0.47603709,-0.47633982,0.15012848,0.6639649,0.029420871,-0.15239397,-0.19785972,-0.34381187,0.0049117524,0.36028597,0.07631391,-0.27181163,0.42180106,-0.3361201,-0.16214146,0.66852,-0.23835288,0.13174032,0.44499213,-0.09143066,0.0012356676,-0.13764322,0.12927961,-0.055711403,0.115049034,-0.33919758,0.38838708,0.15052776,0.04091537,-0.1136465,-0.44588852,-0.22371002,-0.000488773,0.098822825,-0.3743201,-0.22569017,0.09849274,0.50010383,-0.2970558,-0.0052089337,0.56017774,-0.12997998,0.23907152,0.5448663,0.81190664,-0.25954923,0.30191496,-0.24794571,-0.22121593,-0.5476478,-0.35195273,-1.5868534,0.5925439,0.20872816,-0.39992267,0.022911593,-1.0908412,-0.052755307,-0.3713779,0.39514017,-0.039849848,0.19900317,0.1554079,-0.102013305,0.024863139,-0.5058202,-0.07578765,-0.08815829,-0.17063858,0.058122624,0.9298289,0.4098679,-0.24577002,-0.24850209,0.34137738,-0.34486723,0.14095068,0.45167583,0.5825906,0.040059917,-0.3582615,0.35234967,-0.41007257,-0.4500519,0.111068934,0.2182998,-0.060325257,-0.17694296,-0.31198758,-0.19431794,0.44352868,0.22824463,-0.2941857,0.045743246,0.27082896,-0.11432445,0.36871204,1.3986084,0.08548351,0.16929796,-0.1134618,0.04094617,0.109494954,-0.35788786,0.6896539,-0.14018728,-0.23231778,-0.20062068,0.12927802,-0.17329687,-0.042443804,-0.34484947,-0.57062155,0.31233615,-0.26955575,0.5911229,-0.34646207,-0.07551125,-0.05835906,0.061532877,-0.044079114,0.59025526,-0.1795487,0.1266192,0.0074898694,-0.3638312,-0.25886637,0.18639761,0.118908145,0.09668103,-0.19411306,0.024323478,-0.45568419,0.323652,0.15139768,-0.22878167,0.012289475,0.34822005,0.3399085,-0.14850113,0.18280154,-0.4005009,0.61153996,-0.17856622,0.08389843,0.12352607,0.43245247,-0.0235616,0.06155794,-0.654749,1.3894409,-0.10914585,-0.14445135,-0.5352164,-0.20523195,0.24517927,-0.3817907,0.12056912,0.3776345,0.158243,-0.37447572,0.2717783,0.9153328,0.12350393,0.050922688,-0.00088571385,-0.20021155,-0.19070353,0.5339015,0.52356577,-0.14356892,-0.4666979,0.3862377,-0.622384,0.5899342,-0.15311867,0.9063704,0.16782175,-0.12537849,0.08587067,0.37259483,0.26932698,2.2306058,-0.10616034,0.016138464,-0.91628563,0.4096293,0.2094648,0.03795008,0.0007420429,-0.2310675,-0.14651613,0.005970929,0.07501337,0.27842534,0.39699596,-0.05735918,-0.056530654,-0.43787056,0.39041334,-0.3555222,0.2743283,-0.09298085,0.09146119,-0.41013107,-0.22463523,0.8446893,-0.10130762,-0.37230963,-0.19946238,-0.050372068,0.51550865,-0.03628562,-0.36599517,0.559249,-0.48433027,-0.2782788,-0.47918943,0.045248266,0.5249892,-0.16870406,-0.04937099,-0.010630662,-0.29202235,0.15716928,-0.28089538,-0.06835487,0.45256323,-0.31345737,0.13546395,-0.04221297,-0.19030029,-0.16156091,0.041331157,0.15023592,0.32094523,0.16021693,-0.074873775,0.3864841,-0.161712,0.4650537,0.07470868,5.36525,0.1150804,-0.41980472,-0.0911078,0.1652153,-0.014134087,-0.13527256,-0.12080679,-0.13855252,-0.32284135,0.029365327,0.06748174,0.14481044,0.12240488,-0.5892255,0.03120039,-0.8444637,-0.2504289,0.11286994,-0.105146445,-0.07659121,-0.42676872,0.48230842,-0.31471354,0.005270345,0.041011,0.40835103,-0.50690335,-0.10377389,0.69609946,0.18073076,-0.00059389137,-0.12117425,-0.17200238,-0.1324711,-0.69335127,-0.09159745,0.3761409,-0.23118135,-0.05500138,0.51772183,-0.4037114,-0.30215073,0.06304804,-0.122205235,0.03083463,0.06398962,0.9530778,0.2751656,-0.28002763,0.06547006,-0.17893302,-0.07878922,0.0014360845,0.3488859,-0.08042189,0.1318881,-0.3044997,0.31314516,0.5569196,0.7136424,-0.698277,0.45150876,0.2387727,0.4081961,0.807038,-0.12160483,0.2827477,0.07145005,0.61632127]"}	2026-11-28 22:42:58.18096
34	138222	INSERT	product_variants	5	\N	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	2026-11-28 22:43:05.810341
35	138222	INSERT	product_variants	6	\N	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 0}	2026-11-28 22:43:25.397478
36	138222	INSERT	tickets	3	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:44:39.371463
37	138222	INSERT	ticket_details	3	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 3, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 2, "processed_qty": 0}	2026-11-28 22:44:39.371463
38	138222	INSERT	ticket_details	4	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 4, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 4, "processed_qty": 0}	2026-11-28 22:44:39.371463
39	138222	INSERT	ticket_details	5	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 30, "detail_id": 5, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 6, "processed_qty": 0}	2026-11-28 22:44:39.371463
40	138222	INSERT	ticket_details	6	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 6, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 5, "processed_qty": 0}	2026-11-28 22:44:39.371463
41	138222	INSERT	ticket_details	7	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 7, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 3, "processed_qty": 0}	2026-11-28 22:44:39.371463
42	127837	UPDATE	tickets	3	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:44:43.464423
43	127837	UPDATE	ticket_details	4	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 4, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 4, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=4", "quantity": 20, "detail_id": 4, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 4, "processed_qty": 20}	2026-11-28 22:44:55.024124
44	127837	UPDATE	ticket_details	5	{"note": null, "is_diff": false, "qr_code": null, "quantity": 30, "detail_id": 5, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 6, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=6", "quantity": 30, "detail_id": 5, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 6, "processed_qty": 30}	2026-11-28 22:45:06.476781
45	127837	UPDATE	tickets	3	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:45:18.286308
46	127837	UPDATE	tickets	3	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:45:41.497829
47	127837	UPDATE	tickets	3	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:46:53.319267
48	127837	UPDATE	tickets	3	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 22:46:54.749979
49	127837	UPDATE	ticket_details	3	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 3, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 2, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=2", "quantity": 20, "detail_id": 3, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 2, "processed_qty": 20}	2026-11-28 22:47:15.770058
50	127837	UPDATE	ticket_details	7	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 7, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 3, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=3", "quantity": 20, "detail_id": 7, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 3, "processed_qty": 20}	2026-11-28 22:47:28.827556
51	127837	UPDATE	ticket_details	6	{"note": null, "is_diff": false, "qr_code": null, "quantity": 20, "detail_id": 6, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 5, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=5", "quantity": 20, "detail_id": 6, "ticket_id": 3, "created_at": "2026-11-28T22:44:39.371463", "variant_id": 5, "processed_qty": 20}	2026-11-28 22:48:01.959535
52	127837	UPDATE	product_variants	4	{"sku": "AD-SO-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:54.784002", "is_deleted": false, "product_id": 3, "variant_id": 4, "reserved_stock": 0}	{"sku": "AD-SO-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:54.784002", "is_deleted": false, "product_id": 3, "variant_id": 4, "reserved_stock": 0}	2026-11-28 22:48:05.351457
53	127837	UPDATE	product_variants	6	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 0}	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 0}	2026-11-28 22:48:05.351457
54	127837	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-42", "size": "42", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:07.186249", "is_deleted": false, "product_id": 1, "variant_id": 2, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-42", "size": "42", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:07.186249", "is_deleted": false, "product_id": 1, "variant_id": 2, "reserved_stock": 0}	2026-11-28 22:48:05.351457
55	127837	UPDATE	product_variants	3	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 0, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 0}	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 0}	2026-11-28 22:48:05.351457
56	127837	UPDATE	product_variants	5	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	2026-11-28 22:48:05.351457
57	127837	UPDATE	tickets	3	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 3, "batch_code": "LH01", "created_at": "2026-11-28T22:44:39.371463", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0001", "ticket_type": "IMPORT", "completed_at": "2026-11-28T22:48:05.351457"}	2026-11-28 22:48:05.351457
58	138222	INSERT	tickets	4	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 4, "batch_code": "LH-261128-002", "created_at": "2026-11-28T22:49:06.638169", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0002", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:49:06.638169
59	138222	INSERT	ticket_details	8	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 8, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 5, "processed_qty": 0}	2026-11-28 22:49:06.638169
60	138222	UPDATE	product_variants	5	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 5}	2026-11-28 22:49:06.638169
61	138222	INSERT	ticket_details	9	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 9, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 6, "processed_qty": 0}	2026-11-28 22:49:06.638169
62	138222	UPDATE	product_variants	6	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 0}	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 10}	2026-11-28 22:49:06.638169
63	138222	INSERT	ticket_details	10	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 2, "detail_id": 10, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 3, "processed_qty": 0}	2026-11-28 22:49:06.638169
64	138222	UPDATE	product_variants	3	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 0}	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 2}	2026-11-28 22:49:06.638169
65	127837	UPDATE	tickets	4	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 4, "batch_code": "LH-261128-002", "created_at": "2026-11-28T22:49:06.638169", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0002", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 4, "batch_code": "LH-261128-002", "created_at": "2026-11-28T22:49:06.638169", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0002", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 22:49:11.16565
66	127837	UPDATE	ticket_details	8	{"note": null, "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 8, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 5, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":1}]", "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 8, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 5, "processed_qty": 5}	2026-11-28 22:49:14.092768
67	127837	UPDATE	ticket_details	9	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 9, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 6, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 9, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 6, "processed_qty": 10}	2026-11-28 22:49:16.336679
68	127837	UPDATE	ticket_details	10	{"note": null, "is_diff": false, "qr_code": null, "quantity": 2, "detail_id": 10, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 3, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 2, "detail_id": 10, "ticket_id": 4, "created_at": "2026-11-28T22:49:06.638169", "variant_id": 3, "processed_qty": 2}	2026-11-28 22:49:18.424245
69	127837	UPDATE	product_variants	5	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 5}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 15, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	2026-11-28 22:49:20.910829
70	127837	UPDATE	product_variants	6	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 10}	{"sku": "AD-ASV-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:43:25.397478", "is_deleted": false, "product_id": 4, "variant_id": 6, "reserved_stock": 0}	2026-11-28 22:49:20.910829
71	127837	UPDATE	product_variants	3	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 2}	{"sku": "NI-NBPL-WHI-40", "size": "40", "color": "WHITE", "stock": 18, "status": true, "created_at": "2026-11-28T22:41:29.655118", "is_deleted": false, "product_id": 2, "variant_id": 3, "reserved_stock": 0}	2026-11-28 22:49:20.910829
72	127837	UPDATE	tickets	4	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 4, "batch_code": "LH-261128-002", "created_at": "2026-11-28T22:49:06.638169", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0002", "ticket_type": "EXPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 4, "batch_code": "LH-261128-002", "created_at": "2026-11-28T22:49:06.638169", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0002", "ticket_type": "EXPORT", "completed_at": "2026-11-28T22:49:20.910829"}	2026-11-28 22:49:20.910829
73	138222	INSERT	tickets	5	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 23:05:14.499799
74	138222	INSERT	ticket_details	11	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 120, "detail_id": 11, "ticket_id": 5, "created_at": "2026-11-28T23:05:14.499799", "variant_id": 1, "processed_qty": 0}	2026-11-28 23:05:14.499799
75	127837	UPDATE	tickets	5	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 23:05:32.128579
76	138222	INSERT	tickets	6	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 6, "batch_code": "LH-261128-003", "created_at": "2026-11-28T23:06:05.842422", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0003", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:06:05.842422
77	138222	INSERT	ticket_details	12	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 12, "ticket_id": 6, "created_at": "2026-11-28T23:06:05.842422", "variant_id": 5, "processed_qty": 0}	2026-11-28 23:06:05.842422
78	138222	UPDATE	product_variants	5	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 15, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 15, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 5}	2026-11-28 23:06:05.842422
79	127837	UPDATE	tickets	5	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 23:06:08.095445
80	127837	UPDATE	tickets	6	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 6, "batch_code": "LH-261128-003", "created_at": "2026-11-28T23:06:05.842422", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0003", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 6, "batch_code": "LH-261128-003", "created_at": "2026-11-28T23:06:05.842422", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0003", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:06:09.648551
81	127837	UPDATE	ticket_details	12	{"note": null, "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 12, "ticket_id": 6, "created_at": "2026-11-28T23:06:05.842422", "variant_id": 5, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":3},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-03\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 5, "detail_id": 12, "ticket_id": 6, "created_at": "2026-11-28T23:06:05.842422", "variant_id": 5, "processed_qty": 5}	2026-11-28 23:06:12.016901
82	127837	UPDATE	product_variants	5	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 15, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 5}	{"sku": "VA-VOSC-BLA-40", "size": "40", "color": "BLACK", "stock": 10, "status": true, "created_at": "2026-11-28T22:43:05.810341", "is_deleted": false, "product_id": 5, "variant_id": 5, "reserved_stock": 0}	2026-11-28 23:06:14.292535
83	127837	UPDATE	tickets	6	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 6, "batch_code": "LH-261128-003", "created_at": "2026-11-28T23:06:05.842422", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0003", "ticket_type": "EXPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 6, "batch_code": "LH-261128-003", "created_at": "2026-11-28T23:06:05.842422", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0003", "ticket_type": "EXPORT", "completed_at": "2026-11-28T23:06:14.292535"}	2026-11-28 23:06:14.292535
84	127837	UPDATE	tickets	5	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-11-28 23:06:17.346105
85	127837	UPDATE	ticket_details	11	{"note": null, "is_diff": false, "qr_code": null, "quantity": 120, "detail_id": 11, "ticket_id": 5, "created_at": "2026-11-28T23:05:14.499799", "variant_id": 1, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=5&vid=1", "quantity": 120, "detail_id": 11, "ticket_id": 5, "created_at": "2026-11-28T23:05:14.499799", "variant_id": 1, "processed_qty": 120}	2026-11-28 23:06:26.797306
86	127837	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 10, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 130, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	2026-11-28 23:06:29.537238
87	127837	UPDATE	tickets	5	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 5, "batch_code": "LH02", "created_at": "2026-11-28T23:05:14.499799", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261128-0002", "ticket_type": "IMPORT", "completed_at": "2026-11-28T23:06:29.537238"}	2026-11-28 23:06:29.537238
88	138222	INSERT	tickets	7	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:03.107925
89	138222	INSERT	ticket_details	13	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 100, "detail_id": 13, "ticket_id": 7, "created_at": "2026-11-28T23:10:03.107925", "variant_id": 1, "processed_qty": 0}	2026-11-28 23:10:03.107925
90	138222	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 130, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 130, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 101}	2026-11-28 23:10:03.107925
91	127837	UPDATE	tickets	7	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:07.260348
92	127837	UPDATE	tickets	7	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:09.10527
93	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:10.098062
94	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:12.501814
95	127837	UPDATE	tickets	7	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	2026-11-28 23:10:13.135574
96	127837	UPDATE	ticket_details	13	{"note": null, "is_diff": false, "qr_code": null, "quantity": 100, "detail_id": 13, "ticket_id": 7, "created_at": "2026-11-28T23:10:03.107925", "variant_id": 1, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-03\\",\\"qty\\":2},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":2},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-04\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-04\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-04\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"2-03\\",\\"qty\\":2},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"3-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"3-03\\",\\"qty\\":2}]", "is_diff": false, "qr_code": null, "quantity": 100, "detail_id": 13, "ticket_id": 7, "created_at": "2026-11-28T23:10:03.107925", "variant_id": 1, "processed_qty": 100}	2026-11-28 23:10:17.627788
97	127837	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 130, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 101}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	2026-11-28 23:10:20.613759
98	127837	UPDATE	tickets	7	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 7, "batch_code": "LH-261128-004", "created_at": "2026-11-28T23:10:03.107925", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0004", "ticket_type": "EXPORT", "completed_at": "2026-11-28T23:10:20.613759"}	2026-11-28 23:10:20.613759
99	138222	INSERT	tickets	8	\N	{"status": "PENDING", "is_diff": false, "staff_id": 333011, "ticket_id": 8, "batch_code": "LH01", "created_at": "2026-12-01T16:17:10.826602", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261201-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 16:17:10.826602
100	138222	INSERT	ticket_details	14	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 14, "ticket_id": 8, "created_at": "2026-12-01T16:17:10.826602", "variant_id": 4, "processed_qty": 0}	2026-12-01 16:17:10.826602
101	333011	UPDATE	tickets	8	{"status": "PENDING", "is_diff": false, "staff_id": 333011, "ticket_id": 8, "batch_code": "LH01", "created_at": "2026-12-01T16:17:10.826602", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261201-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 333011, "ticket_id": 8, "batch_code": "LH01", "created_at": "2026-12-01T16:17:10.826602", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261201-0001", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 16:17:15.304976
102	333011	UPDATE	ticket_details	14	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 14, "ticket_id": 8, "created_at": "2026-12-01T16:17:10.826602", "variant_id": 4, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=8&vid=4", "quantity": 10, "detail_id": 14, "ticket_id": 8, "created_at": "2026-12-01T16:17:10.826602", "variant_id": 4, "processed_qty": 10}	2026-12-01 16:17:25.592574
103	333011	UPDATE	product_variants	4	{"sku": "AD-SO-WHI-40", "size": "40", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:54.784002", "is_deleted": false, "product_id": 3, "variant_id": 4, "reserved_stock": 0}	{"sku": "AD-SO-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:41:54.784002", "is_deleted": false, "product_id": 3, "variant_id": 4, "reserved_stock": 0}	2026-12-01 16:17:29.198253
104	333011	UPDATE	tickets	8	{"status": "PROCESSING", "is_diff": false, "staff_id": 333011, "ticket_id": 8, "batch_code": "LH01", "created_at": "2026-12-01T16:17:10.826602", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261201-0001", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 333011, "ticket_id": 8, "batch_code": "LH01", "created_at": "2026-12-01T16:17:10.826602", "is_deleted": false, "manager_id": 138222, "ticket_code": "PN-261201-0001", "ticket_type": "IMPORT", "completed_at": "2026-12-01T16:17:29.198253"}	2026-12-01 16:17:29.198253
105	127837	UPDATE	tickets	2	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-12-01 16:40:47.599658
106	127837	UPDATE	ticket_details	2	{"note": null, "is_diff": false, "qr_code": null, "quantity": 1, "detail_id": 2, "ticket_id": 2, "created_at": "2026-11-28T22:33:09.051541", "variant_id": 1, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"3-03\\",\\"qty\\":1}]", "is_diff": false, "qr_code": null, "quantity": 1, "detail_id": 2, "ticket_id": 2, "created_at": "2026-11-28T22:33:09.051541", "variant_id": 1, "processed_qty": 1}	2026-12-01 16:41:01.018154
107	127837	UPDATE	product_variants	1	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 1}	{"sku": "NI-NAF1-WHI-40", "size": "40", "color": "WHITE", "stock": 29, "status": true, "created_at": "2026-11-26T21:07:42.021326", "is_deleted": false, "product_id": 1, "variant_id": 1, "reserved_stock": 0}	2026-12-01 16:41:02.786177
108	127837	UPDATE	tickets	2	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 2, "batch_code": "LH-261128-001", "created_at": "2026-11-28T22:33:09.051541", "is_deleted": false, "manager_id": 138222, "ticket_code": "PX-261128-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-01T16:41:02.786177"}	2026-12-01 16:41:02.786177
109	118999	INSERT	product_variants	7	\N	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 0}	2026-12-01 16:43:54.862322
110	118999	INSERT	tickets	9	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 9, "batch_code": "LH02", "created_at": "2026-12-01T16:44:11.984647", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 16:44:11.984647
111	118999	INSERT	ticket_details	15	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 90, "detail_id": 15, "ticket_id": 9, "created_at": "2026-12-01T16:44:11.984647", "variant_id": 7, "processed_qty": 0}	2026-12-01 16:44:11.984647
112	127837	UPDATE	tickets	9	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 9, "batch_code": "LH02", "created_at": "2026-12-01T16:44:11.984647", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 9, "batch_code": "LH02", "created_at": "2026-12-01T16:44:11.984647", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0002", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 16:44:16.669497
113	127837	UPDATE	ticket_details	15	{"note": null, "is_diff": false, "qr_code": null, "quantity": 90, "detail_id": 15, "ticket_id": 9, "created_at": "2026-12-01T16:44:11.984647", "variant_id": 7, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=9&vid=7", "quantity": 90, "detail_id": 15, "ticket_id": 9, "created_at": "2026-12-01T16:44:11.984647", "variant_id": 7, "processed_qty": 90}	2026-12-01 16:44:26.728557
114	127837	UPDATE	product_variants	7	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 0, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 0}	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 90, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 0}	2026-12-01 16:44:30.410203
115	127837	UPDATE	ticket_details	15	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=9&vid=7", "quantity": 90, "detail_id": 15, "ticket_id": 9, "created_at": "2026-12-01T16:44:11.984647", "variant_id": 7, "processed_qty": 90}	{"note": "[{\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"03\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"04\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"05\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 3, \\"slot\\": \\"03\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 2, \\"slot\\": \\"03\\", \\"tier\\": \\"2\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 2, \\"slot\\": \\"01\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"2\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"2\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"03\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"04\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"05\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"4\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"4\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"03\\", \\"tier\\": \\"4\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"04\\", \\"tier\\": \\"4\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 4, \\"slot\\": \\"05\\", \\"tier\\": \\"4\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 2, \\"slot\\": \\"03\\", \\"tier\\": \\"2\\", \\"shelf_id\\": \\"1\\", \\"shelf_name\\": \\"A\\", \\"variant_id\\": \\"7\\"}, {\\"qty\\": 1, \\"slot\\": \\"01\\", \\"tier\\": \\"3\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"7\\"}]", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=9&vid=7", "quantity": 90, "detail_id": 15, "ticket_id": 9, "created_at": "2026-12-01T16:44:11.984647", "variant_id": 7, "processed_qty": 90}	2026-12-01 16:44:30.410203
116	127837	UPDATE	tickets	9	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 9, "batch_code": "LH02", "created_at": "2026-12-01T16:44:11.984647", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0002", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 9, "batch_code": "LH02", "created_at": "2026-12-01T16:44:11.984647", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0002", "ticket_type": "IMPORT", "completed_at": "2026-12-01T16:44:30.410203"}	2026-12-01 16:44:30.410203
117	118999	INSERT	tickets	10	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-12-01 16:45:42.729576
118	118999	INSERT	ticket_details	16	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 70, "detail_id": 16, "ticket_id": 10, "created_at": "2026-12-01T16:45:42.729576", "variant_id": 7, "processed_qty": 0}	2026-12-01 16:45:42.729576
119	118999	UPDATE	product_variants	7	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 90, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 0}	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 90, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 70}	2026-12-01 16:45:42.729576
120	127837	UPDATE	tickets	10	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-12-01 16:45:45.530304
121	127837	UPDATE	tickets	10	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-12-01 16:46:06.19279
122	127837	UPDATE	tickets	10	{"status": "PAUSED", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	2026-12-01 16:46:09.937631
123	127837	UPDATE	ticket_details	16	{"note": null, "is_diff": false, "qr_code": null, "quantity": 70, "detail_id": 16, "ticket_id": 10, "created_at": "2026-12-01T16:45:42.729576", "variant_id": 7, "processed_qty": 0}	{"note": "[{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"1\\",\\"slot_code\\":\\"2-03\\",\\"qty\\":2},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-04\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"1-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"3-01\\",\\"qty\\":1},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-03\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-04\\",\\"qty\\":4},{\\"shelf_id\\":\\"2\\",\\"slot_code\\":\\"4-05\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-01\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-02\\",\\"qty\\":4},{\\"shelf_id\\":\\"3\\",\\"slot_code\\":\\"1-03\\",\\"qty\\":3}]", "is_diff": false, "qr_code": null, "quantity": 70, "detail_id": 16, "ticket_id": 10, "created_at": "2026-12-01T16:45:42.729576", "variant_id": 7, "processed_qty": 70}	2026-12-01 16:46:19.237499
124	127837	UPDATE	product_variants	7	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 90, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 70}	{"sku": "AD-SO-BLA-42", "size": "42", "color": "BLACK", "stock": 20, "status": true, "created_at": "2026-12-01T16:43:54.862322", "is_deleted": false, "product_id": 3, "variant_id": 7, "reserved_stock": 0}	2026-12-01 16:46:21.216353
125	127837	UPDATE	tickets	10	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 10, "batch_code": "LH-261201-001", "created_at": "2026-12-01T16:45:42.729576", "is_deleted": false, "manager_id": 118999, "ticket_code": "PX-261201-0001", "ticket_type": "EXPORT", "completed_at": "2026-12-01T16:46:21.216353"}	2026-12-01 16:46:21.216353
126	118999	INSERT	tickets	11	\N	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 11, "batch_code": "LH03", "created_at": "2026-12-01T17:05:25.845059", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0003", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 17:05:25.845059
127	118999	INSERT	ticket_details	17	\N	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 17, "ticket_id": 11, "created_at": "2026-12-01T17:05:25.845059", "variant_id": 2, "processed_qty": 0}	2026-12-01 17:05:25.845059
128	127837	UPDATE	tickets	11	{"status": "PENDING", "is_diff": false, "staff_id": 127837, "ticket_id": 11, "batch_code": "LH03", "created_at": "2026-12-01T17:05:25.845059", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0003", "ticket_type": "IMPORT", "completed_at": null}	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 11, "batch_code": "LH03", "created_at": "2026-12-01T17:05:25.845059", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0003", "ticket_type": "IMPORT", "completed_at": null}	2026-12-01 17:06:38.162159
129	127837	UPDATE	ticket_details	17	{"note": null, "is_diff": false, "qr_code": null, "quantity": 10, "detail_id": 17, "ticket_id": 11, "created_at": "2026-12-01T17:05:25.845059", "variant_id": 2, "processed_qty": 0}	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=11&vid=2", "quantity": 10, "detail_id": 17, "ticket_id": 11, "created_at": "2026-12-01T17:05:25.845059", "variant_id": 2, "processed_qty": 10}	2026-12-01 17:06:49.601816
130	127837	UPDATE	product_variants	2	{"sku": "NI-NAF1-WHI-42", "size": "42", "color": "WHITE", "stock": 20, "status": true, "created_at": "2026-11-28T22:41:07.186249", "is_deleted": false, "product_id": 1, "variant_id": 2, "reserved_stock": 0}	{"sku": "NI-NAF1-WHI-42", "size": "42", "color": "WHITE", "stock": 30, "status": true, "created_at": "2026-11-28T22:41:07.186249", "is_deleted": false, "product_id": 1, "variant_id": 2, "reserved_stock": 0}	2026-12-01 17:06:53.369416
131	127837	UPDATE	ticket_details	17	{"note": "", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=11&vid=2", "quantity": 10, "detail_id": 17, "ticket_id": 11, "created_at": "2026-12-01T17:05:25.845059", "variant_id": 2, "processed_qty": 10}	{"note": "[{\\"qty\\": 4, \\"slot\\": \\"01\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"2\\"}, {\\"qty\\": 4, \\"slot\\": \\"02\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"3\\", \\"shelf_name\\": \\"C\\", \\"variant_id\\": \\"2\\"}, {\\"qty\\": 2, \\"slot\\": \\"01\\", \\"tier\\": \\"1\\", \\"shelf_id\\": \\"2\\", \\"shelf_name\\": \\"B\\", \\"variant_id\\": \\"2\\"}]", "is_diff": false, "qr_code": "https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=11&vid=2", "quantity": 10, "detail_id": 17, "ticket_id": 11, "created_at": "2026-12-01T17:05:25.845059", "variant_id": 2, "processed_qty": 10}	2026-12-01 17:06:53.369416
132	127837	UPDATE	tickets	11	{"status": "PROCESSING", "is_diff": false, "staff_id": 127837, "ticket_id": 11, "batch_code": "LH03", "created_at": "2026-12-01T17:05:25.845059", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0003", "ticket_type": "IMPORT", "completed_at": null}	{"status": "COMPLETED", "is_diff": false, "staff_id": 127837, "ticket_id": 11, "batch_code": "LH03", "created_at": "2026-12-01T17:05:25.845059", "is_deleted": false, "manager_id": 118999, "ticket_code": "PN-261201-0003", "ticket_type": "IMPORT", "completed_at": "2026-12-01T17:06:53.369416"}	2026-12-01 17:06:53.369416
\.


--
-- TOC entry 5311 (class 0 OID 51232)
-- Dependencies: 257
-- Data for Name: ticket_details; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.ticket_details (detail_id, ticket_id, variant_id, quantity, processed_qty, created_at, qr_code, note, is_diff) FROM stdin;
1	1	1	10	10	2026-11-26 21:07:58.950475	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=1&vid=1		f
4	3	4	20	20	2026-11-28 22:44:39.371463	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=4		f
5	3	6	30	30	2026-11-28 22:44:39.371463	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=6		f
3	3	2	20	20	2026-11-28 22:44:39.371463	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=2		f
7	3	3	20	20	2026-11-28 22:44:39.371463	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=3		f
6	3	5	20	20	2026-11-28 22:44:39.371463	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=3&vid=5		f
8	4	5	5	5	2026-11-28 22:49:06.638169	\N	[{"shelf_id":"3","slot_code":"2-01","qty":4},{"shelf_id":"3","slot_code":"2-02","qty":1}]	f
9	4	6	10	10	2026-11-28 22:49:06.638169	\N	[{"shelf_id":"1","slot_code":"1-01","qty":4},{"shelf_id":"1","slot_code":"1-02","qty":4},{"shelf_id":"1","slot_code":"1-03","qty":2}]	f
10	4	3	2	2	2026-11-28 22:49:06.638169	\N	[{"shelf_id":"2","slot_code":"3-01","qty":2}]	f
12	6	5	5	5	2026-11-28 23:06:05.842422	\N	[{"shelf_id":"3","slot_code":"2-02","qty":3},{"shelf_id":"3","slot_code":"2-03","qty":2}]	f
11	5	1	120	120	2026-11-28 23:05:14.499799	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=5&vid=1		f
13	7	1	100	100	2026-11-28 23:10:03.107925	\N	[{"shelf_id":"1","slot_code":"2-01","qty":4},{"shelf_id":"1","slot_code":"2-02","qty":4},{"shelf_id":"1","slot_code":"2-03","qty":2},{"shelf_id":"1","slot_code":"1-01","qty":4},{"shelf_id":"1","slot_code":"1-02","qty":4},{"shelf_id":"1","slot_code":"1-03","qty":2},{"shelf_id":"2","slot_code":"1-01","qty":4},{"shelf_id":"2","slot_code":"1-02","qty":4},{"shelf_id":"2","slot_code":"1-03","qty":4},{"shelf_id":"2","slot_code":"1-04","qty":4},{"shelf_id":"2","slot_code":"1-05","qty":4},{"shelf_id":"2","slot_code":"4-01","qty":4},{"shelf_id":"2","slot_code":"4-02","qty":4},{"shelf_id":"2","slot_code":"4-03","qty":4},{"shelf_id":"2","slot_code":"4-04","qty":4},{"shelf_id":"2","slot_code":"4-05","qty":4},{"shelf_id":"3","slot_code":"1-01","qty":4},{"shelf_id":"3","slot_code":"1-02","qty":4},{"shelf_id":"3","slot_code":"1-03","qty":4},{"shelf_id":"3","slot_code":"1-04","qty":4},{"shelf_id":"3","slot_code":"1-05","qty":4},{"shelf_id":"3","slot_code":"2-01","qty":4},{"shelf_id":"3","slot_code":"2-02","qty":4},{"shelf_id":"3","slot_code":"2-03","qty":2},{"shelf_id":"3","slot_code":"3-01","qty":4},{"shelf_id":"3","slot_code":"3-02","qty":4},{"shelf_id":"3","slot_code":"3-03","qty":2}]	f
14	8	4	10	10	2026-12-01 16:17:10.826602	https://countless-henna-obtain.ngrok-free.dev/Shoe_Warehouse/check_QR.php?tid=8&vid=4		f
2	2	1	1	1	2026-11-28 22:33:09.051541	\N	[{"shelf_id":"3","slot_code":"3-03","qty":1}]	f
15	9	7	90	90	2026-12-01 16:44:11.984647	https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=9&vid=7	[{"qty": 4, "slot": "02", "tier": "3", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "01", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "02", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "03", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "04", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "05", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 3, "slot": "03", "tier": "3", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 2, "slot": "03", "tier": "2", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 2, "slot": "01", "tier": "3", "shelf_id": "3", "shelf_name": "C", "variant_id": "7"}, {"qty": 4, "slot": "01", "tier": "2", "shelf_id": "1", "shelf_name": "A", "variant_id": "7"}, {"qty": 4, "slot": "02", "tier": "2", "shelf_id": "1", "shelf_name": "A", "variant_id": "7"}, {"qty": 4, "slot": "01", "tier": "1", "shelf_id": "1", "shelf_name": "A", "variant_id": "7"}, {"qty": 4, "slot": "02", "tier": "1", "shelf_id": "1", "shelf_name": "A", "variant_id": "7"}, {"qty": 4, "slot": "01", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "02", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "03", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "04", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "05", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "01", "tier": "4", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "02", "tier": "4", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "03", "tier": "4", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "04", "tier": "4", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 4, "slot": "05", "tier": "4", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}, {"qty": 2, "slot": "03", "tier": "2", "shelf_id": "1", "shelf_name": "A", "variant_id": "7"}, {"qty": 1, "slot": "01", "tier": "3", "shelf_id": "2", "shelf_name": "B", "variant_id": "7"}]	f
16	10	7	70	70	2026-12-01 16:45:42.729576	\N	[{"shelf_id":"1","slot_code":"1-01","qty":4},{"shelf_id":"1","slot_code":"1-02","qty":4},{"shelf_id":"1","slot_code":"2-01","qty":4},{"shelf_id":"1","slot_code":"2-02","qty":4},{"shelf_id":"1","slot_code":"2-03","qty":2},{"shelf_id":"2","slot_code":"1-01","qty":4},{"shelf_id":"2","slot_code":"1-02","qty":4},{"shelf_id":"2","slot_code":"1-03","qty":4},{"shelf_id":"2","slot_code":"1-04","qty":4},{"shelf_id":"2","slot_code":"1-05","qty":4},{"shelf_id":"2","slot_code":"3-01","qty":1},{"shelf_id":"2","slot_code":"4-01","qty":4},{"shelf_id":"2","slot_code":"4-02","qty":4},{"shelf_id":"2","slot_code":"4-03","qty":4},{"shelf_id":"2","slot_code":"4-04","qty":4},{"shelf_id":"2","slot_code":"4-05","qty":4},{"shelf_id":"3","slot_code":"1-01","qty":4},{"shelf_id":"3","slot_code":"1-02","qty":4},{"shelf_id":"3","slot_code":"1-03","qty":3}]	f
17	11	2	10	10	2026-12-01 17:05:25.845059	https://countless-henna-obtain.ngrok-free.dev/KLTN/-Shoe_Warehouse/check_QR.php?tid=11&vid=2	[{"qty": 4, "slot": "01", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "2"}, {"qty": 4, "slot": "02", "tier": "1", "shelf_id": "3", "shelf_name": "C", "variant_id": "2"}, {"qty": 2, "slot": "01", "tier": "1", "shelf_id": "2", "shelf_name": "B", "variant_id": "2"}]	f
\.


--
-- TOC entry 5313 (class 0 OID 51242)
-- Dependencies: 259
-- Data for Name: ticket_import_temp; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.ticket_import_temp (temp_id, ticket_id, variant_id, expected_qty, actual_qty, scanned_image, status, discrepancy_type, note, staff_id, created_at, putaway_locations, is_diff, qr_code) FROM stdin;
\.


--
-- TOC entry 5315 (class 0 OID 51253)
-- Dependencies: 261
-- Data for Name: tickets; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.tickets (ticket_id, ticket_code, ticket_type, status, manager_id, staff_id, created_at, batch_code, completed_at, is_deleted, is_diff) FROM stdin;
1	PN-261126-0001	IMPORT	COMPLETED	118999	333011	2026-11-26 21:07:58.950475	LH01	2026-11-26 21:08:59.692156	f	f
3	PN-261128-0001	IMPORT	COMPLETED	138222	127837	2026-11-28 22:44:39.371463	LH01	2026-11-28 22:48:05.351457	f	f
4	PX-261128-0002	EXPORT	COMPLETED	138222	127837	2026-11-28 22:49:06.638169	LH-261128-002	2026-11-28 22:49:20.910829	f	f
6	PX-261128-0003	EXPORT	COMPLETED	138222	127837	2026-11-28 23:06:05.842422	LH-261128-003	2026-11-28 23:06:14.292535	f	f
5	PN-261128-0002	IMPORT	COMPLETED	138222	127837	2026-11-28 23:05:14.499799	LH02	2026-11-28 23:06:29.537238	f	f
7	PX-261128-0004	EXPORT	COMPLETED	138222	127837	2026-11-28 23:10:03.107925	LH-261128-004	2026-11-28 23:10:20.613759	f	f
8	PN-261201-0001	IMPORT	COMPLETED	138222	333011	2026-12-01 16:17:10.826602	LH01	2026-12-01 16:17:29.198253	f	f
2	PX-261128-0001	EXPORT	COMPLETED	138222	127837	2026-11-28 22:33:09.051541	LH-261128-001	2026-12-01 16:41:02.786177	f	f
9	PN-261201-0002	IMPORT	COMPLETED	118999	127837	2026-12-01 16:44:11.984647	LH02	2026-12-01 16:44:30.410203	f	f
10	PX-261201-0001	EXPORT	COMPLETED	118999	127837	2026-12-01 16:45:42.729576	LH-261201-001	2026-12-01 16:46:21.216353	f	f
11	PN-261201-0003	IMPORT	COMPLETED	118999	127837	2026-12-01 17:05:25.845059	LH03	2026-12-01 17:06:53.369416	f	f
\.


--
-- TOC entry 5317 (class 0 OID 51263)
-- Dependencies: 263
-- Data for Name: transactions; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.transactions (transaction_id, transaction_type, variant_id, quantity, user_id, reference_id, created_at) FROM stdin;
1	IMPORT	1	10	333011	PN-261126-0001	2026-11-26 21:08:59.692156
2	IMPORT	4	20	127837	PN-261128-0001	2026-11-28 22:48:05.351457
3	IMPORT	6	30	127837	PN-261128-0001	2026-11-28 22:48:05.351457
4	IMPORT	2	20	127837	PN-261128-0001	2026-11-28 22:48:05.351457
5	IMPORT	3	20	127837	PN-261128-0001	2026-11-28 22:48:05.351457
6	IMPORT	5	20	127837	PN-261128-0001	2026-11-28 22:48:05.351457
7	EXPORT	5	5	127837	PX-261128-0002	2026-11-28 22:49:20.910829
8	EXPORT	6	10	127837	PX-261128-0002	2026-11-28 22:49:20.910829
9	EXPORT	3	2	127837	PX-261128-0002	2026-11-28 22:49:20.910829
10	EXPORT	5	5	127837	PX-261128-0003	2026-11-28 23:06:14.292535
11	IMPORT	1	120	127837	PN-261128-0002	2026-11-28 23:06:29.537238
12	EXPORT	1	100	127837	PX-261128-0004	2026-11-28 23:10:20.613759
13	IMPORT	4	10	333011	PN-261201-0001	2026-12-01 16:17:29.198253
14	EXPORT	1	1	127837	PX-261128-0001	2026-12-01 16:41:02.786177
15	IMPORT	7	90	127837	PN-261201-0002	2026-12-01 16:44:30.410203
16	EXPORT	7	70	127837	PX-261201-0001	2026-12-01 16:46:21.216353
17	IMPORT	2	10	127837	PN-261201-0003	2026-12-01 17:06:53.369416
\.


--
-- TOC entry 5320 (class 0 OID 51271)
-- Dependencies: 266
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.users (user_id, password_hash, full_name, role, status, created_at, is_deleted, phone_number, address) FROM stdin;
138222	$2y$10$VdzcwyYojuQCtGNWBD1HzOFLdBHknI34vFzXTtPe9yEheiZXytK/a	Phan Quốc Kiệt	MANAGER	t	2026-03-31 13:12:46.232382	f	0901234500	23 Lê Lợi, Phường Bến Thành, Quận 1, TP.HCM
506714	$2y$10$LSkU2aKw6vyCyoeHyA15Pe.kP/JFhR32K8Xa4838MKapz/CMtLNwG	Phan Kiet	STAFF	t	2026-03-31 13:12:46.232382	f	0933445566	10 Hoàng Diệu, Quận Ba Đình, Hà Nội
790487	$2y$10$oBqkXk35nx9pEHZS.xWxz.kW90YjgXO5pv/BBJBMS5D3cDxOWqvSS	Quoc Kiet	STAFF	t	2026-03-31 13:12:46.232382	t	0944556677	11 Bạch Đằng, Quận Hồng Bàng, Hải Phòng
971647	$2y$10$gxMB28Affm1TMJ.kUIKZ/uQEbj2ap2ldl6UtU6zDsLWPLifgV4oJ6	kiet123	STAFF	t	2026-03-31 13:12:46.232382	f	0955667788	12 Quang Trung, TP. Đà Lạt, Lâm Đồng
969873	$2y$10$UWHS9vPoVGqTE3jbdIZZpOrPoCZVu6kVZWaKN.CY9.IWAVigdG05e	Nguyễn Văn An	MANAGER	t	2026-04-26 23:35:41.762905	f	\N	\N
118999	$2y$10$Fc3.PnmFidTPOJMbbgPDUeXX40mn6qiOxtL9xczs7O8rCaOCox/SK	Nguyễn Anh Tuấn	MANAGER	t	2026-04-26 23:43:26.305638	f	0901234512	245 Dương Quảng Hàm, Gò Vấp, TP.CHM
698489	$2y$10$VdzcwyYojuQCtGNWBD1HzOFLdBHknI34vFzXTtPe9yEheiZXytK/a	Mai Văn Vũ	ADMIN	t	2026-05-22 23:57:40.470946	f	0123456980	23 Lê Lợi, Phường Bến Thành, Quận 1, TP.HCM
992001	$2y$10$bxoICqHTu6MoKTT8gDMkN.sWi5NUn0lK8d6aRK.OIjBXuqZB4ig.a	kiettest	STAFF	t	2026-04-02 23:09:25.594093	t	\N	\N
581968	$2y$10$7xWX2U64aA.GWeoJqidGd.iP4QYIQdAZGYICo7txUiY3r7hYVwgky	kiettest456	STAFF	t	2026-05-23 01:08:16.103685	f	\N	\N
711594	$2y$10$f86nxwquQB5QMKrWUfb1pudKTVmUwtZxi2ClDlvxtnbaWNQJw2ene	Nguyễn Văn Mạnh	STAFF	t	2026-03-31 13:12:46.232382	f	0987654321	789 Trần Hưng Đạo, Quận Sơn Trà, Đà Nẵng
333011	$2y$10$MIlF4hYtfwwlUYGyvv7.T.Ki2xiXFPPNOiWI.zXMVomiKf9YvoTa6	Trần Thị Yến	STAFF	t	2026-03-31 13:12:46.232382	f	0901234500	85 Nguyễn Huệ, Quận Ninh Kiều, Cần Thơ
127837	$2y$10$elCYTBuKYuG5HNnbFhWH8.SF9nNwWdTe9gwsdZUFnoYE7kqypPRpW	kietdz	STAFF	t	2026-03-31 13:12:46.232382	f	0966778899	13 Nguyễn Trãi, Quận 5, TP.HCM
\.


--
-- TOC entry 5330 (class 0 OID 0)
-- Dependencies: 240
-- Name: ai_forecasts_forecast_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.ai_forecasts_forecast_id_seq', 1, false);


--
-- TOC entry 5331 (class 0 OID 0)
-- Dependencies: 241
-- Name: categories_category_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.categories_category_id_seq', 17, true);


--
-- TOC entry 5332 (class 0 OID 0)
-- Dependencies: 243
-- Name: inventory_inventory_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.inventory_inventory_id_seq', 1, false);


--
-- TOC entry 5333 (class 0 OID 0)
-- Dependencies: 244
-- Name: pending_imports_approval_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.pending_imports_approval_id_seq', 2, true);


--
-- TOC entry 5334 (class 0 OID 0)
-- Dependencies: 246
-- Name: product_variants_variant_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.product_variants_variant_id_seq', 42, true);


--
-- TOC entry 5335 (class 0 OID 0)
-- Dependencies: 247
-- Name: product_variants_variant_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.product_variants_variant_id_seq1', 7, true);


--
-- TOC entry 5336 (class 0 OID 0)
-- Dependencies: 249
-- Name: products_product_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.products_product_id_seq', 39, true);


--
-- TOC entry 5337 (class 0 OID 0)
-- Dependencies: 250
-- Name: products_product_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.products_product_id_seq1', 5, true);


--
-- TOC entry 5338 (class 0 OID 0)
-- Dependencies: 252
-- Name: shelves_shelf_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.shelves_shelf_id_seq', 4, true);


--
-- TOC entry 5339 (class 0 OID 0)
-- Dependencies: 253
-- Name: shelves_shelf_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.shelves_shelf_id_seq1', 1, false);


--
-- TOC entry 5340 (class 0 OID 0)
-- Dependencies: 255
-- Name: system_audit_logs_audit_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.system_audit_logs_audit_id_seq', 132, true);


--
-- TOC entry 5341 (class 0 OID 0)
-- Dependencies: 256
-- Name: system_logs_log_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.system_logs_log_id_seq', 3, true);


--
-- TOC entry 5342 (class 0 OID 0)
-- Dependencies: 258
-- Name: ticket_details_detail_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.ticket_details_detail_id_seq', 17, true);


--
-- TOC entry 5343 (class 0 OID 0)
-- Dependencies: 260
-- Name: ticket_import_temp_temp_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.ticket_import_temp_temp_id_seq', 10, true);


--
-- TOC entry 5344 (class 0 OID 0)
-- Dependencies: 262
-- Name: tickets_ticket_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.tickets_ticket_id_seq', 11, true);


--
-- TOC entry 5345 (class 0 OID 0)
-- Dependencies: 264
-- Name: transactions_transaction_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.transactions_transaction_id_seq', 617, true);


--
-- TOC entry 5346 (class 0 OID 0)
-- Dependencies: 265
-- Name: transactions_transaction_id_seq1; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.transactions_transaction_id_seq1', 17, true);


--
-- TOC entry 5347 (class 0 OID 0)
-- Dependencies: 267
-- Name: users_user_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.users_user_id_seq', 51, true);


--
-- TOC entry 5103 (class 2606 OID 51292)
-- Name: categories categories_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (category_id);


--
-- TOC entry 5106 (class 2606 OID 51294)
-- Name: product_variants product_variants_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_pkey PRIMARY KEY (variant_id);


--
-- TOC entry 5108 (class 2606 OID 51296)
-- Name: product_variants product_variants_sku_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_sku_key UNIQUE (sku);


--
-- TOC entry 5110 (class 2606 OID 51298)
-- Name: products products_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_pkey PRIMARY KEY (product_id);


--
-- TOC entry 5112 (class 2606 OID 51300)
-- Name: shelves shelves_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.shelves
    ADD CONSTRAINT shelves_pkey PRIMARY KEY (shelf_id);


--
-- TOC entry 5114 (class 2606 OID 51302)
-- Name: shelves shelves_shelf_name_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.shelves
    ADD CONSTRAINT shelves_shelf_name_key UNIQUE (shelf_name);


--
-- TOC entry 5116 (class 2606 OID 51304)
-- Name: system_audit_logs system_audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.system_audit_logs
    ADD CONSTRAINT system_audit_logs_pkey PRIMARY KEY (audit_id);


--
-- TOC entry 5118 (class 2606 OID 51306)
-- Name: ticket_details ticket_details_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_pkey PRIMARY KEY (detail_id);


--
-- TOC entry 5120 (class 2606 OID 51308)
-- Name: ticket_import_temp ticket_import_temp_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT ticket_import_temp_pkey PRIMARY KEY (temp_id);


--
-- TOC entry 5122 (class 2606 OID 51310)
-- Name: tickets tickets_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_pkey PRIMARY KEY (ticket_id);


--
-- TOC entry 5124 (class 2606 OID 51312)
-- Name: tickets tickets_ticket_code_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_ticket_code_key UNIQUE (ticket_code);


--
-- TOC entry 5126 (class 2606 OID 51314)
-- Name: transactions transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_pkey PRIMARY KEY (transaction_id);


--
-- TOC entry 5128 (class 2606 OID 51316)
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (user_id);


--
-- TOC entry 5104 (class 1259 OID 51317)
-- Name: unique_category_name_active; Type: INDEX; Schema: public; Owner: postgres
--

CREATE UNIQUE INDEX unique_category_name_active ON public.categories USING btree (category_name) WHERE (is_deleted = false);


--
-- TOC entry 5142 (class 2620 OID 51318)
-- Name: categories trg_audit_categories; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_categories AFTER INSERT OR DELETE OR UPDATE ON public.categories FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5143 (class 2620 OID 51319)
-- Name: product_variants trg_audit_product_variants; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_product_variants AFTER INSERT OR DELETE OR UPDATE ON public.product_variants FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5145 (class 2620 OID 51320)
-- Name: products trg_audit_products; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_products AFTER INSERT OR DELETE OR UPDATE ON public.products FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5146 (class 2620 OID 51321)
-- Name: ticket_details trg_audit_ticket_details; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_ticket_details AFTER INSERT OR DELETE OR UPDATE ON public.ticket_details FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5147 (class 2620 OID 51322)
-- Name: tickets trg_audit_tickets; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_tickets AFTER INSERT OR DELETE OR UPDATE ON public.tickets FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5148 (class 2620 OID 51323)
-- Name: users trg_audit_users; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_audit_users AFTER INSERT OR DELETE OR UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.fn_log_system_changes();


--
-- TOC entry 5144 (class 2620 OID 51324)
-- Name: product_variants trg_clean_shelf_layout_on_delete; Type: TRIGGER; Schema: public; Owner: postgres
--

CREATE TRIGGER trg_clean_shelf_layout_on_delete AFTER DELETE OR UPDATE ON public.product_variants FOR EACH ROW EXECUTE FUNCTION public.fn_clean_variant_from_shelves();


--
-- TOC entry 5129 (class 2606 OID 51325)
-- Name: categories fk_categories_created_by; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT fk_categories_created_by FOREIGN KEY (created_by) REFERENCES public.users(user_id);


--
-- TOC entry 5135 (class 2606 OID 51330)
-- Name: ticket_import_temp fk_temp_staff; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_staff FOREIGN KEY (staff_id) REFERENCES public.users(user_id);


--
-- TOC entry 5136 (class 2606 OID 51335)
-- Name: ticket_import_temp fk_temp_ticket; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_ticket FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5137 (class 2606 OID 51340)
-- Name: ticket_import_temp fk_temp_variant; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_import_temp
    ADD CONSTRAINT fk_temp_variant FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5130 (class 2606 OID 51345)
-- Name: product_variants product_variants_product_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_product_id_fkey FOREIGN KEY (product_id) REFERENCES public.products(product_id) ON DELETE CASCADE;


--
-- TOC entry 5131 (class 2606 OID 51350)
-- Name: products products_category_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_fkey FOREIGN KEY (category_id) REFERENCES public.categories(category_id);


--
-- TOC entry 5132 (class 2606 OID 51355)
-- Name: products products_created_by_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_created_by_fkey FOREIGN KEY (created_by) REFERENCES public.users(user_id);


--
-- TOC entry 5133 (class 2606 OID 51360)
-- Name: ticket_details ticket_details_ticket_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_ticket_id_fkey FOREIGN KEY (ticket_id) REFERENCES public.tickets(ticket_id) ON DELETE CASCADE;


--
-- TOC entry 5134 (class 2606 OID 51365)
-- Name: ticket_details ticket_details_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.ticket_details
    ADD CONSTRAINT ticket_details_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id);


--
-- TOC entry 5138 (class 2606 OID 51370)
-- Name: tickets tickets_manager_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_manager_id_fkey FOREIGN KEY (manager_id) REFERENCES public.users(user_id);


--
-- TOC entry 5139 (class 2606 OID 51375)
-- Name: tickets tickets_staff_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_staff_id_fkey FOREIGN KEY (staff_id) REFERENCES public.users(user_id);


--
-- TOC entry 5140 (class 2606 OID 51380)
-- Name: transactions transactions_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(user_id);


--
-- TOC entry 5141 (class 2606 OID 51385)
-- Name: transactions transactions_variant_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_variant_id_fkey FOREIGN KEY (variant_id) REFERENCES public.product_variants(variant_id) ON DELETE CASCADE;


--
-- TOC entry 5328 (class 0 OID 0)
-- Dependencies: 26
-- Name: SCHEMA public; Type: ACL; Schema: -; Owner: postgres
--

REVOKE USAGE ON SCHEMA public FROM PUBLIC;


-- Completed on 2026-12-01 18:37:52

--
-- PostgreSQL database dump complete
--

\unrestrict woBsmXaUlTPMM4I2hFtBj6rNOcii7be5fZK9k2Dc3ufZ0Q4YXcOS3ojHbIflY3q


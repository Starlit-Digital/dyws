-- MariaDB schema for core and bundled plugins. See INSTALL.md.
CREATE TABLE IF NOT EXISTS orders (
 cancellation_window_minutes BIGINT NOT NULL DEFAULT 0 CHECK(cancellation_window_minutes BETWEEN 0 AND 1440),
 customer_cancelled_at BIGINT,
 cancellation_payment_state VARCHAR(128) NOT NULL DEFAULT '',
 discount BIGINT NOT NULL DEFAULT 0 CHECK(discount>=0), deal_json LONGTEXT NOT NULL DEFAULT '{}',
 customer_email VARCHAR(255) NOT NULL DEFAULT '', customer_id VARCHAR(128),
 currency VARCHAR(128) NOT NULL DEFAULT 'CAD', payment_provider VARCHAR(128) NOT NULL DEFAULT 'demo',
 address_json LONGTEXT NOT NULL DEFAULT '{}', plugin_data_json LONGTEXT NOT NULL DEFAULT '{}',
 order_location_json LONGTEXT NOT NULL DEFAULT '{}', delivery_address_id VARCHAR(128),
 id VARCHAR(128) PRIMARY KEY, tenant VARCHAR(128) NOT NULL, request_key VARCHAR(128) NOT NULL, fingerprint VARCHAR(255) NOT NULL,
 tracking_hash VARCHAR(128) NOT NULL, tracking_expires BIGINT NOT NULL, status VARCHAR(128) NOT NULL,
 payment_status VARCHAR(128) NOT NULL, fulfillment VARCHAR(128) NOT NULL, customer_name VARCHAR(128) NOT NULL, customer_phone VARCHAR(128) NOT NULL,
 address LONGTEXT NOT NULL, notes LONGTEXT NOT NULL, lines_json LONGTEXT NOT NULL,
 subtotal BIGINT NOT NULL CHECK(subtotal>=0), tax BIGINT NOT NULL CHECK(tax>=0), delivery_fee BIGINT NOT NULL DEFAULT 0, total BIGINT NOT NULL CHECK(total>=0),
 fulfillment_meta_json LONGTEXT NOT NULL DEFAULT '{}',
 tip BIGINT NOT NULL DEFAULT 0 CHECK(tip>=0 AND tip%100=0), driver_id VARCHAR(128), created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, UNIQUE(tenant,request_key), UNIQUE(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS orders_tenant_created ON orders(tenant,created_at);
CREATE TABLE IF NOT EXISTS events(id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,status VARCHAR(128) NOT NULL,actor VARCHAR(128) NOT NULL,created_at BIGINT NOT NULL,FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS payments(id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,kind VARCHAR(128) NOT NULL CHECK(kind IN ('capture','refund')),amount BIGINT NOT NULL CHECK(amount>0),created_at BIGINT NOT NULL,UNIQUE(tenant,order_id,kind),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS locations(tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,driver_id VARCHAR(128) NOT NULL,latitude DOUBLE NOT NULL,longitude DOUBLE NOT NULL,accuracy DOUBLE NOT NULL,recorded_at BIGINT NOT NULL,PRIMARY KEY(tenant,order_id),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS sessions(token_hash VARCHAR(128) PRIMARY KEY,tenant VARCHAR(128) NOT NULL,role VARCHAR(128) NOT NULL,subject VARCHAR(255) NOT NULL,expires_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS limits(bucket VARCHAR(128) PRIMARY KEY,hits BIGINT NOT NULL,expires_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS payment_attempts (
 tenant VARCHAR(128) NOT NULL, order_id VARCHAR(128) NOT NULL, nonce VARCHAR(128) NOT NULL, session_id VARCHAR(255) UNIQUE,
 payment_intent VARCHAR(128), checkout_url LONGTEXT, status VARCHAR(128) NOT NULL, amount BIGINT NOT NULL, currency VARCHAR(128) NOT NULL,
 created_at BIGINT NOT NULL, PRIMARY KEY(tenant,order_id),
 FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS payment_events (tenant VARCHAR(128) NOT NULL,event_id VARCHAR(255) NOT NULL,created_at BIGINT NOT NULL,PRIMARY KEY(tenant,event_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS payment_refund_deltas (tenant VARCHAR(128) NOT NULL,event_id VARCHAR(255) NOT NULL,order_id VARCHAR(128) NOT NULL,amount BIGINT NOT NULL CHECK(amount>0),subtotal BIGINT NOT NULL,tax BIGINT NOT NULL,delivery_fee BIGINT NOT NULL,created_at BIGINT NOT NULL,tip BIGINT NOT NULL DEFAULT 0 CHECK(tip>=0),PRIMARY KEY(tenant,event_id),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS location_shares (
 tenant VARCHAR(128) NOT NULL, order_id VARCHAR(128) NOT NULL, driver_id VARCHAR(128) NOT NULL,
 sharing_hash VARCHAR(128) NOT NULL, auth_hash VARCHAR(128) NOT NULL, source VARCHAR(128) NOT NULL,
 expires_at BIGINT NOT NULL, PRIMARY KEY(tenant,order_id),
 FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS realtime_versions(channel VARCHAR(128) PRIMARY KEY,revision VARCHAR(128) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS delivery_runs (
 tenant VARCHAR(128) NOT NULL,id VARCHAR(128) NOT NULL,driver_id VARCHAR(128) NOT NULL,
 status VARCHAR(128) NOT NULL CHECK(status IN ('planned','active','completed','cancelled')),
 request_key VARCHAR(128) NOT NULL,revision BIGINT NOT NULL,created_at BIGINT NOT NULL,updated_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,id),UNIQUE(tenant,request_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
ALTER TABLE delivery_runs ADD COLUMN IF NOT EXISTS open_driver VARCHAR(128) AS (IF(status IN ('planned','active'),driver_id,NULL)) VIRTUAL;
CREATE UNIQUE INDEX IF NOT EXISTS delivery_runs_one_open_driver ON delivery_runs(tenant,open_driver);
CREATE TABLE IF NOT EXISTS delivery_run_stops (
 tenant VARCHAR(128) NOT NULL,run_id VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,position BIGINT NOT NULL CHECK(position>0),active BIGINT NOT NULL CHECK(active IN (0,1)),
 PRIMARY KEY(tenant,run_id,order_id),
 FOREIGN KEY(tenant,run_id) REFERENCES delivery_runs(tenant,id),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
ALTER TABLE delivery_run_stops ADD COLUMN IF NOT EXISTS open_order VARCHAR(128) AS (IF(active=1,order_id,NULL)) VIRTUAL;
CREATE UNIQUE INDEX IF NOT EXISTS delivery_run_one_open_order ON delivery_run_stops(tenant,open_order);
CREATE INDEX IF NOT EXISTS delivery_run_stop_order ON delivery_run_stops(tenant,run_id,position);

CREATE TABLE IF NOT EXISTS guest_details (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, token_hash VARCHAR(128) NOT NULL,
 customer_name VARCHAR(128) NOT NULL, customer_phone VARCHAR(128) NOT NULL,
 customer_email VARCHAR(255) NOT NULL DEFAULT '', default_address_id VARCHAR(128), expires_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,id), UNIQUE(tenant,token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS guest_details_expiry ON guest_details(tenant,expires_at);
CREATE TABLE IF NOT EXISTS guest_addresses (
 tenant VARCHAR(128) NOT NULL, profile_id VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL,
 delivery_address_id VARCHAR(128), label VARCHAR(128) NOT NULL, address_json LONGTEXT NOT NULL, created_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,profile_id,id),
 FOREIGN KEY(tenant,profile_id) REFERENCES guest_details(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE INDEX IF NOT EXISTS orders_driver_tips ON orders(tenant,driver_id,status);
CREATE INDEX IF NOT EXISTS events_order_status ON events(tenant,order_id,status,created_at);

CREATE TABLE IF NOT EXISTS cancellation_jobs (
 tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,next_attempt BIGINT NOT NULL,
 lease VARCHAR(128) NOT NULL DEFAULT '',lease_until BIGINT NOT NULL DEFAULT 0,attempts BIGINT NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant,order_id),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS integration_keys (
 id VARCHAR(128) NOT NULL, tenant VARCHAR(128) NOT NULL, token_hash VARCHAR(128) NOT NULL UNIQUE,
 name VARCHAR(128) NOT NULL, scopes_json LONGTEXT NOT NULL, parent_id VARCHAR(128),
 created_at BIGINT NOT NULL, expires_at BIGINT NOT NULL, revoked_at BIGINT,
 last_used_at BIGINT, PRIMARY KEY(tenant,id),
 FOREIGN KEY(tenant,parent_id) REFERENCES integration_keys(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS integration_keys_parent ON integration_keys(tenant,parent_id);
CREATE TABLE IF NOT EXISTS integration_audit (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant VARCHAR(128) NOT NULL, key_id VARCHAR(128),
 actor VARCHAR(128) NOT NULL, action VARCHAR(128) NOT NULL, outcome VARCHAR(255) NOT NULL, created_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS integration_audit_tenant ON integration_audit(tenant,created_at);

CREATE TABLE IF NOT EXISTS business_events (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant VARCHAR(128) NOT NULL, order_id VARCHAR(128) NOT NULL,
 version BIGINT NOT NULL DEFAULT 1, kind VARCHAR(128) NOT NULL, source_id VARCHAR(255) NOT NULL,
 payload_json LONGTEXT NOT NULL, created_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS business_events_tenant ON business_events(tenant,id);
CREATE INDEX IF NOT EXISTS business_events_order ON business_events(tenant,order_id,kind,id);

CREATE TABLE IF NOT EXISTS customers (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, email VARCHAR(255) NOT NULL,
 created_at BIGINT NOT NULL, verified_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,id), UNIQUE(tenant,email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS customer_links (
 tenant VARCHAR(128) NOT NULL, token_hash VARCHAR(128) NOT NULL, email VARCHAR(255) NOT NULL,
 expires_at BIGINT NOT NULL, PRIMARY KEY(tenant,token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS customer_links_expiry ON customer_links(tenant,expires_at);
CREATE TABLE IF NOT EXISTS customer_sessions (
 tenant VARCHAR(128) NOT NULL, token_hash VARCHAR(128) NOT NULL, customer_id VARCHAR(128) NOT NULL,
 expires_at BIGINT NOT NULL, PRIMARY KEY(tenant,token_hash),
 FOREIGN KEY(tenant,customer_id) REFERENCES customers(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS customer_sessions_expiry ON customer_sessions(tenant,expires_at);
CREATE INDEX IF NOT EXISTS orders_customer_history ON orders(tenant,customer_id,created_at,id);
CREATE TABLE IF NOT EXISTS customer_driver_reports (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant VARCHAR(128) NOT NULL, customer_id VARCHAR(128) NOT NULL,
 order_id VARCHAR(128) NOT NULL, driver_id VARCHAR(128) NOT NULL, reason VARCHAR(128) NOT NULL,
 details LONGTEXT NOT NULL, created_at BIGINT NOT NULL,
 UNIQUE(tenant,customer_id,order_id),
 FOREIGN KEY(tenant,customer_id) REFERENCES customers(tenant,id),
 FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS customer_driver_blocks (
 tenant VARCHAR(128) NOT NULL, customer_id VARCHAR(128) NOT NULL, driver_id VARCHAR(128) NOT NULL,
 source_order_id VARCHAR(128) NOT NULL, created_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,customer_id,driver_id),
 FOREIGN KEY(tenant,customer_id) REFERENCES customers(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS deal_claims (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, owner VARCHAR(128) NOT NULL, deal_id VARCHAR(128) NOT NULL,
 deal_json LONGTEXT NOT NULL, claimed_at BIGINT NOT NULL, expires_at BIGINT NOT NULL,
 active BIGINT NOT NULL DEFAULT 0 CHECK(active IN (0,1)), used_order_id VARCHAR(128),
 PRIMARY KEY(tenant,id), UNIQUE(tenant,owner,deal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS deal_claims_owner ON deal_claims(tenant,owner,active,expires_at);

CREATE INDEX IF NOT EXISTS deal_claims_expiry ON deal_claims(tenant,expires_at);

CREATE TABLE IF NOT EXISTS delivery_addresses (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, address_key VARCHAR(128) NOT NULL,
 address_json LONGTEXT NOT NULL, address_text LONGTEXT NOT NULL, created_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,id), UNIQUE(tenant,address_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS customer_delivery_addresses (
 tenant VARCHAR(128) NOT NULL, customer_id VARCHAR(128) NOT NULL, address_id VARCHAR(128) NOT NULL,
 first_used_at BIGINT NOT NULL, last_used_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,customer_id,address_id),
 FOREIGN KEY(tenant,customer_id) REFERENCES customers(tenant,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant,address_id) REFERENCES delivery_addresses(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS customer_delivery_addresses_recent ON customer_delivery_addresses(tenant,customer_id,last_used_at DESC,address_id);
CREATE INDEX IF NOT EXISTS orders_missing_delivery_address ON orders(tenant,id);
CREATE INDEX IF NOT EXISTS guest_missing_delivery_address ON guest_addresses(tenant,profile_id,id);

CREATE TABLE IF NOT EXISTS drivers (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, name VARCHAR(128) NOT NULL,
 profile_icon VARCHAR(128) NOT NULL DEFAULT 'car', vehicle_type VARCHAR(128) NOT NULL DEFAULT '', vehicle_color VARCHAR(128) NOT NULL DEFAULT '',
 password_hash VARCHAR(255) NOT NULL, active BIGINT NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
 PRIMARY KEY(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS admin_credentials (tenant VARCHAR(128) PRIMARY KEY, password_hash VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS account_migrations (tenant VARCHAR(128) PRIMARY KEY, completed_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS osm_address_geography (
 tenant VARCHAR(128) NOT NULL,address_hash VARCHAR(128) NOT NULL,
 latitude DOUBLE,longitude DOUBLE,status VARCHAR(128) NOT NULL CHECK(status IN ('located','unmatched')),
 updated_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,address_hash),
 CHECK(latitude IS NULL OR latitude BETWEEN -90 AND 90),
 CHECK(longitude IS NULL OR longitude BETWEEN -180 AND 180),
 CHECK((status='located' AND latitude IS NOT NULL AND longitude IS NOT NULL) OR (status='unmatched' AND latitude IS NULL AND longitude IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS osm_geocode_leases (
 tenant VARCHAR(128) NOT NULL,address_hash VARCHAR(128) NOT NULL,token VARCHAR(128) NOT NULL,expires_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,address_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS printer_devices (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, name VARCHAR(128) NOT NULL, location_id VARCHAR(128) NOT NULL,
 profile VARCHAR(128) NOT NULL, enabled BIGINT NOT NULL DEFAULT 1, created_at BIGINT NOT NULL, order_cursor BIGINT NOT NULL DEFAULT 0,
 enrollment_hash VARCHAR(128) NOT NULL, enrollment_expires BIGINT NOT NULL,
 token_hash VARCHAR(128), device_id VARCHAR(128), last_seen BIGINT, device_status VARCHAR(128) NOT NULL DEFAULT 'unpaired',
 PRIMARY KEY(tenant,id), UNIQUE(tenant,token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS printer_jobs (
 tenant VARCHAR(128) NOT NULL, id VARCHAR(128) NOT NULL, printer_id VARCHAR(128) NOT NULL, order_id VARCHAR(128),
 dedupe_key VARCHAR(255) NOT NULL, kind VARCHAR(128) NOT NULL, state VARCHAR(128) NOT NULL DEFAULT 'queued',
 payload LONGTEXT NOT NULL, lease_hash VARCHAR(128), lease_until BIGINT, attempts BIGINT NOT NULL DEFAULT 0,
 created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL,
 PRIMARY KEY(tenant,id), UNIQUE(tenant,printer_id,dedupe_key),
 FOREIGN KEY(tenant,printer_id) REFERENCES printer_devices(tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS printer_jobs_pending ON printer_jobs(tenant,printer_id,state,created_at);
CREATE TABLE IF NOT EXISTS printer_audit (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant VARCHAR(128) NOT NULL, printer_id VARCHAR(128) NOT NULL, job_id VARCHAR(128),
 action VARCHAR(128) NOT NULL, created_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS accommodation_settings (
    tenant VARCHAR(128) PRIMARY KEY,
    settings_json LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS accommodation_stays (
    tenant VARCHAR(128) NOT NULL,
    id VARCHAR(128) NOT NULL,
    request_key VARCHAR(128) NOT NULL,
    fingerprint VARCHAR(255) NOT NULL,
    room VARCHAR(128) NOT NULL,
    arrival VARCHAR(128) NOT NULL,
    departure VARCHAR(128) NOT NULL,
    quote_json LONGTEXT NOT NULL,
    guest_json LONGTEXT NOT NULL,
    status VARCHAR(128) NOT NULL CHECK(status IN ('confirmed','cancelled','checked_in','checked_out','no_show')),
    email_state VARCHAR(128) NOT NULL DEFAULT 'pending',
    created_at BIGINT NOT NULL,
    PRIMARY KEY (tenant, id),
    UNIQUE (tenant, request_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS accommodation_stay_dates ON accommodation_stays (tenant, arrival, departure);
CREATE TABLE IF NOT EXISTS accommodation_nights (
    tenant VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    room VARCHAR(128) NOT NULL,
    night VARCHAR(128) NOT NULL,
    units BIGINT NOT NULL DEFAULT 1 CHECK(units BETWEEN 1 AND 500),
    PRIMARY KEY (tenant, stay, night),
    FOREIGN KEY (tenant, stay) REFERENCES accommodation_stays(tenant, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS accommodation_night_inventory ON accommodation_nights (tenant, room, night);
CREATE TABLE IF NOT EXISTS accommodation_events (
    tenant VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    actor VARCHAR(128) NOT NULL,
    status VARCHAR(128) NOT NULL,
    occurred_at BIGINT NOT NULL,
    FOREIGN KEY (tenant, stay) REFERENCES accommodation_stays(tenant, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS accommodation_payments (
    tenant VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    amount BIGINT NOT NULL,
    currency VARCHAR(128) NOT NULL,
    nonce VARCHAR(128) NOT NULL,
    return_url LONGTEXT NOT NULL,
    hold_until BIGINT NOT NULL,
    state VARCHAR(128) NOT NULL DEFAULT 'pending',
    session_id VARCHAR(255),
    checkout_url LONGTEXT,
    intent VARCHAR(255),
    refund_id VARCHAR(128),
    refund_started BIGINT,
    PRIMARY KEY (tenant,stay),
    FOREIGN KEY (tenant,stay) REFERENCES accommodation_stays(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS accommodation_photos (
    tenant VARCHAR(128) NOT NULL,
    id VARCHAR(128) NOT NULL,
    encoded LONGTEXT NOT NULL,
    PRIMARY KEY (tenant,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS accommodation_balances (
    tenant VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    amount BIGINT NOT NULL,
    currency VARCHAR(128) NOT NULL,
    nonce VARCHAR(128) NOT NULL,
    return_url LONGTEXT NOT NULL,
    hold_until BIGINT NOT NULL,
    state VARCHAR(128) NOT NULL DEFAULT 'pending',
    session_id VARCHAR(255),
    checkout_url LONGTEXT,
    intent VARCHAR(255),
    PRIMARY KEY (tenant,stay),
    FOREIGN KEY (tenant,stay) REFERENCES accommodation_stays(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS accommodation_refunds (
    tenant VARCHAR(128) NOT NULL,
    id VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    request_key VARCHAR(128) NOT NULL,
    intent VARCHAR(255) NOT NULL,
    amount BIGINT NOT NULL,
    currency VARCHAR(128) NOT NULL,
    state VARCHAR(128) NOT NULL DEFAULT 'pending',
    provider_id VARCHAR(128),
    created_at BIGINT NOT NULL,
    PRIMARY KEY (tenant,id),
    UNIQUE (tenant,stay,request_key,intent),
    FOREIGN KEY (tenant,stay) REFERENCES accommodation_stays (tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS accommodation_refund_intent ON accommodation_refunds (tenant,stay,intent);

CREATE TABLE IF NOT EXISTS accommodation_room_assignments (
    tenant VARCHAR(128) NOT NULL,
    stay VARCHAR(128) NOT NULL,
    unit VARCHAR(128) NOT NULL,
    PRIMARY KEY (tenant,stay,unit),
    FOREIGN KEY (tenant,stay) REFERENCES accommodation_stays(tenant,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS accommodation_assignments_unit ON accommodation_room_assignments (tenant,unit);
CREATE TABLE IF NOT EXISTS accommodation_housekeeping (
    tenant VARCHAR(128) NOT NULL,
    unit VARCHAR(128) NOT NULL,
    state VARCHAR(128) NOT NULL CHECK(state IN ('ready','needs_cleaning')),
    revision BIGINT NOT NULL,
    PRIMARY KEY (tenant,unit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;

CREATE TABLE IF NOT EXISTS order_status_history (tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,states_json LONGTEXT NOT NULL,`cursor` BIGINT NOT NULL,checkpoint BIGINT NOT NULL,PRIMARY KEY(tenant,order_id),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS order_status_edits (id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,action VARCHAR(128) NOT NULL,from_status VARCHAR(128) NOT NULL,to_status VARCHAR(128) NOT NULL,actor VARCHAR(128) NOT NULL,created_at BIGINT NOT NULL,FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS order_archives (tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,role VARCHAR(128) NOT NULL,subject VARCHAR(255) NOT NULL,status VARCHAR(128) NOT NULL,status_event_id BIGINT NOT NULL,created_at BIGINT NOT NULL,PRIMARY KEY(tenant,order_id,role,subject),FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS order_archive_edits (id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,tenant VARCHAR(128) NOT NULL,order_id VARCHAR(128) NOT NULL,role VARCHAR(128) NOT NULL,subject VARCHAR(255) NOT NULL,archived BIGINT NOT NULL,created_at BIGINT NOT NULL,FOREIGN KEY(tenant,order_id) REFERENCES orders(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS payment_processing_trace (
            id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant VARCHAR(128) NOT NULL, occurred_at VARCHAR(128) NOT NULL,
            flow VARCHAR(128) NOT NULL, subject VARCHAR(255), operation VARCHAR(128) NOT NULL, phase VARCHAR(128) NOT NULL,
            correlation VARCHAR(255) NOT NULL, provider_event VARCHAR(255), provider_request VARCHAR(255),
            session VARCHAR(255), intent VARCHAR(255), refund VARCHAR(255), charge VARCHAR(255), attempt VARCHAR(255), amount BIGINT,
            currency VARCHAR(128), outcome VARCHAR(255), http_status BIGINT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
        CREATE INDEX IF NOT EXISTS payment_processing_trace_subject
            ON payment_processing_trace (tenant,flow,subject,id);
        CREATE INDEX IF NOT EXISTS payment_processing_trace_correlation ON payment_processing_trace (tenant,correlation);
        CREATE TRIGGER IF NOT EXISTS payment_processing_trace_immutable_update
            BEFORE UPDATE ON payment_processing_trace FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Payment trace is append only';
        CREATE TRIGGER IF NOT EXISTS payment_processing_trace_immutable_delete
            BEFORE DELETE ON payment_processing_trace FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Payment trace is append only';
CREATE TABLE IF NOT EXISTS appointments (tenant VARCHAR(128) NOT NULL,id VARCHAR(128) NOT NULL,request_key VARCHAR(128) NOT NULL,fingerprint VARCHAR(255) NOT NULL,service VARCHAR(128) NOT NULL,starts_at BIGINT NOT NULL,ends_at BIGINT NOT NULL,customer_json LONGTEXT NOT NULL,token_hash VARCHAR(128) NOT NULL,status VARCHAR(128) NOT NULL CHECK(status IN ('confirmed','cancelled','completed')),created_at BIGINT NOT NULL,resource VARCHAR(128) NOT NULL DEFAULT 'main',service_name VARCHAR(128) NOT NULL DEFAULT '',time_zone VARCHAR(128) NOT NULL DEFAULT '',PRIMARY KEY(tenant,id),UNIQUE(tenant,request_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin; CREATE INDEX IF NOT EXISTS appointments_slots ON appointments(tenant,service,starts_at,ends_at,status);
CREATE INDEX IF NOT EXISTS appointments_resources ON appointments(tenant,resource,starts_at,ends_at,status);
CREATE TABLE IF NOT EXISTS report_email_requests (tenant VARCHAR(128) NOT NULL,request_key VARCHAR(128) NOT NULL,fingerprint VARCHAR(255) NOT NULL,status VARCHAR(128) NOT NULL,created_at BIGINT NOT NULL,PRIMARY KEY(tenant,request_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE TABLE IF NOT EXISTS report_pdf_archive (tenant VARCHAR(128) NOT NULL,id VARCHAR(128) NOT NULL,reference VARCHAR(128) NOT NULL,created_at VARCHAR(128) NOT NULL,name VARCHAR(128) NOT NULL,target VARCHAR(128) NOT NULL,date_from VARCHAR(128) NOT NULL,date_to VARCHAR(128) NOT NULL,currency VARCHAR(128) NOT NULL,fulfillment VARCHAR(128) NOT NULL,snapshot LONGTEXT NOT NULL,sha256 VARCHAR(128) NOT NULL,bytes BIGINT NOT NULL,PRIMARY KEY(tenant,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_nopad_bin;
CREATE INDEX IF NOT EXISTS report_pdf_archive_search ON report_pdf_archive(tenant,date_from,date_to,target,currency,fulfillment);

CREATE OR REPLACE TRIGGER dyws_business_placed AFTER INSERT ON events FOR EACH ROW
 INSERT INTO business_events(tenant,order_id,kind,source_id,payload_json,created_at)
 SELECT tenant,id,'order.placed',CAST(NEW.id AS CHAR),JSON_OBJECT('customerId',customer_id,'provider',payment_provider,'subtotal',subtotal,'currency',currency),NEW.created_at
 FROM orders WHERE tenant=NEW.tenant AND id=NEW.order_id AND NEW.status='placed' AND COALESCE(@dyws_storage_copy,0)=0;

CREATE OR REPLACE TRIGGER dyws_business_order AFTER UPDATE ON orders FOR EACH ROW
 INSERT INTO business_events(tenant,order_id,kind,source_id,payload_json,created_at)
 SELECT NEW.tenant,NEW.id,'order.state',NEW.id,JSON_OBJECT('status',NEW.status,'paymentStatus',NEW.payment_status),UNIX_TIMESTAMP()
 WHERE COALESCE(@dyws_storage_copy,0)=0 AND (OLD.status<>NEW.status OR OLD.payment_status<>NEW.payment_status);

CREATE OR REPLACE TRIGGER dyws_business_refund AFTER INSERT ON payment_refund_deltas FOR EACH ROW
 INSERT INTO business_events(tenant,order_id,kind,source_id,payload_json,created_at)
 SELECT NEW.tenant,NEW.order_id,'payment.refund',NEW.event_id,JSON_OBJECT('subtotal',NEW.subtotal,'amount',NEW.amount),NEW.created_at
 WHERE COALESCE(@dyws_storage_copy,0)=0;

CREATE OR REPLACE TRIGGER dyws_business_checkout AFTER UPDATE ON payment_attempts FOR EACH ROW
 INSERT INTO business_events(tenant,order_id,kind,source_id,payload_json,created_at)
 SELECT NEW.tenant,NEW.order_id,'payment.checkout',NEW.order_id,JSON_OBJECT('status',NEW.status),UNIX_TIMESTAMP()
 WHERE COALESCE(@dyws_storage_copy,0)=0 AND OLD.status<>NEW.status;

CREATE TABLE IF NOT EXISTS dyws_storage (id INT PRIMARY KEY, version INT NOT NULL) ENGINE=InnoDB;
INSERT INTO dyws_storage VALUES (1,1) ON DUPLICATE KEY UPDATE id=id;

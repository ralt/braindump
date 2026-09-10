DO $roles$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='bd_web') THEN CREATE ROLE bd_web LOGIN PASSWORD 'bd_web_local'; END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='bd_oidc') THEN CREATE ROLE bd_oidc LOGIN PASSWORD 'bd_oidc_local'; END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='bd_provider') THEN CREATE ROLE bd_provider LOGIN PASSWORD 'bd_provider_local'; END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='bd_worker') THEN CREATE ROLE bd_worker LOGIN PASSWORD 'bd_worker_local'; END IF;
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='bd_provision') THEN CREATE ROLE bd_provision LOGIN PASSWORD 'bd_provision_local'; END IF;
END;
$roles$;

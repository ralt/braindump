-- Web entry point: password verification and session issuance in one transaction.
-- Locks user before checking the hash. 28000 invalid_credentials for all failed logins.
-- No hash leaves PostgreSQL. Unknown accounts still perform bcrypt work.
CREATE OR REPLACE FUNCTION braindump.authenticate_password(p_email text, p_password text)
RETURNS TABLE(auth_token text, expires_at timestamptz)
LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    v_user public."user"%ROWTYPE;
    v_hash text;
    v_matches boolean;
BEGIN
    IF p_password IS NULL OR octet_length(p_password) NOT BETWEEN 1 AND 72 THEN
        RAISE EXCEPTION 'invalid_credentials' USING ERRCODE = '28000';
    END IF;
    SELECT * INTO v_user FROM public."user" u WHERE u.email = p_email FOR UPDATE;
    v_hash := CASE WHEN v_user.password ~ '^\$2[abxy]\$12\$' THEN v_user.password
        ELSE '$2a$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMUW' END;
    v_matches := public.crypt(p_password, v_hash) = v_hash;
    IF v_user.id IS NULL OR NOT v_user.enabled OR v_user.password IS DISTINCT FROM v_hash OR NOT v_matches THEN
        RAISE EXCEPTION 'invalid_credentials' USING ERRCODE = '28000';
    END IF;
    RETURN QUERY SELECT s.auth_token, s.expires_at FROM braindump.issue_session(v_user.id, 'password') s;
END;
$$;
REVOKE ALL ON FUNCTION braindump.authenticate_password(text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.authenticate_password(text,text) TO bd_web;

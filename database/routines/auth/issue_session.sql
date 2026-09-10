-- Private issuance, called only after password or verified OIDC authentication.
-- Locks user; a fresh token creates a fresh session. Raw tokens are returned once, never stored.
CREATE OR REPLACE FUNCTION braindump.issue_session(p_user uuid, p_method text)
RETURNS TABLE(auth_token text, expires_at timestamptz)
LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    v_revision bigint;
    v_created timestamptz := clock_timestamp();
BEGIN
    SELECT u.credential_revision INTO v_revision FROM public."user" u WHERE u.id = p_user AND u.enabled FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'invalid_credentials' USING ERRCODE = '28000';
    END IF;
    auth_token := encode(public.gen_random_bytes(32), 'hex');
    expires_at := v_created + interval '30 days';
    INSERT INTO braindump.auth_session(token_digest, user_id, credential_revision, authentication_method, created_at, expires_at)
    VALUES (public.digest(auth_token, 'sha256'), p_user, v_revision, p_method, v_created, expires_at);
    RETURN NEXT;
END;
$$;
REVOKE ALL ON FUNCTION braindump.issue_session(uuid,text) FROM PUBLIC;

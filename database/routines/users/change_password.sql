-- Own password change: verify, hash and revoke atomically. Sign in again after success.
-- Serializes on actor row. Retry with the invalidated old token fails closed.
CREATE OR REPLACE FUNCTION braindump.change_password(p_token text, p_current text, p_new text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.require_actor(p_token); v_hash text;
BEGIN
    SELECT u.password INTO v_hash FROM public."user" u WHERE u.id = v_user;
    IF p_current IS NULL OR octet_length(p_current) NOT BETWEEN 1 AND 72 OR v_hash IS NULL
        OR public.crypt(p_current, v_hash) IS DISTINCT FROM v_hash THEN
        RAISE EXCEPTION 'invalid_credentials' USING ERRCODE = '28000';
    END IF;
    UPDATE public."user" SET password = braindump.hash_password(p_new), credential_revision = credential_revision + 1 WHERE id = v_user;
    UPDATE braindump.auth_session SET revoked_at = coalesce(revoked_at, clock_timestamp()) WHERE user_id = v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.change_password(text,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.change_password(text,text,text) TO bd_web;

-- Atomically replace a valid token. Old token is invalid immediately; raw replacement returned once.
CREATE OR REPLACE FUNCTION braindump.rotate_session(p_token text)
RETURNS TABLE(auth_token text,expires_at timestamptz) LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.require_actor(p_token); v_method text;
BEGIN
    SELECT s.authentication_method INTO v_method FROM braindump.auth_session s WHERE s.token_digest=public.digest(p_token,'sha256');
    PERFORM braindump.revoke_session(p_token);
    RETURN QUERY SELECT s.auth_token,s.expires_at FROM braindump.issue_session(v_user,v_method) s;
END;
$$;
REVOKE ALL ON FUNCTION braindump.rotate_session(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.rotate_session(text) TO bd_web;

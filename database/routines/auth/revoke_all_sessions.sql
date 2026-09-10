-- Revokes all own sessions including this one. Requires a valid login; retries fail closed.
CREATE OR REPLACE FUNCTION braindump.revoke_all_sessions(p_token text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.require_actor(p_token);
BEGIN
    UPDATE braindump.auth_session SET revoked_at=coalesce(revoked_at,clock_timestamp()) WHERE user_id=v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.revoke_all_sessions(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.revoke_all_sessions(text) TO bd_web;

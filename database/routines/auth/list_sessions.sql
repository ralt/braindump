-- Own session inventory, excluding token digests; snapshot authorization without row locks.
CREATE OR REPLACE FUNCTION braindump.list_sessions(p_token text)
RETURNS TABLE(id uuid,authentication_method text,created_at timestamptz,expires_at timestamptz,revoked_at timestamptz) LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.read_actor(p_token);
BEGIN
    RETURN QUERY SELECT s.id,s.authentication_method,s.created_at,s.expires_at,s.revoked_at
      FROM braindump.auth_session s WHERE s.user_id=v_user ORDER BY s.created_at,s.id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.list_sessions(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.list_sessions(text) TO bd_web;

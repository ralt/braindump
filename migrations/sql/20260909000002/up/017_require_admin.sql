-- Private current-role check. Admin advisory lock precedes actor/target locks; 42501 on denied authority.
CREATE OR REPLACE FUNCTION braindump.require_admin(p_token text)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid;
BEGIN
    -- Serialize cross-account admin operations before acquiring either user row.
    PERFORM pg_advisory_xact_lock(918327, 1);
    v_actor := braindump.require_actor(p_token);
    IF NOT EXISTS (SELECT 1 FROM public."user" u WHERE u.id=v_actor AND u.roles::jsonb @> '["ROLE_ADMIN"]') THEN
        RAISE EXCEPTION 'admin_required' USING ERRCODE='42501';
    END IF;
    RETURN v_actor;
END;
$$;
REVOKE ALL ON FUNCTION braindump.require_admin(text) FROM PUBLIC;

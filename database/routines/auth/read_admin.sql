-- Private admin read authorization in the same snapshot as the protected data.
CREATE OR REPLACE FUNCTION braindump.read_admin(p_token text)
RETURNS uuid LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor record;
BEGIN
    SELECT * INTO v_actor FROM braindump.resolve_session(p_token);
    IF NOT (v_actor.roles @> '["ROLE_ADMIN"]') THEN RAISE EXCEPTION 'admin_required' USING ERRCODE='42501'; END IF;
    RETURN v_actor.id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.read_admin(text) FROM PUBLIC;

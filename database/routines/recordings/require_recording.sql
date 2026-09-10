-- Private owner-only authorization and locking: user then recording. Unknown and foreign IDs return the same error.
CREATE OR REPLACE FUNCTION braindump.require_recording(p_token text, p_recording uuid)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_actor(p_token);
BEGIN
    PERFORM r.id FROM public.recording r WHERE r.id=p_recording AND r.owner_id=v_actor FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'recording_not_found' USING ERRCODE='P0002'; END IF;
    RETURN v_actor;
END;
$$;
REVOKE ALL ON FUNCTION braindump.require_recording(text,uuid) FROM PUBLIC;

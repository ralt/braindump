-- Private read ownership check; missing and foreign IDs are indistinguishable.
CREATE OR REPLACE FUNCTION braindump.read_recording_owner(p_token text, p_id uuid)
RETURNS uuid LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token);
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.recording r WHERE r.id=p_id AND r.owner_id=v_actor) THEN
        RAISE EXCEPTION 'recording_not_found' USING ERRCODE='P0002';
    END IF;
    RETURN v_actor;
END;
$$;
REVOKE ALL ON FUNCTION braindump.read_recording_owner(text,uuid) FROM PUBLIC;

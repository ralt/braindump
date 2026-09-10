-- Owner-only deletion, replay of own deleted request is harmless; unknown or foreign IDs fail.
CREATE OR REPLACE FUNCTION braindump.delete_recording(p_token text, p_id uuid)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_actor(p_token);
BEGIN
    IF EXISTS(SELECT 1 FROM braindump.recording_usage u WHERE u.recording_id=p_id AND u.user_id=v_actor)
       AND NOT EXISTS(SELECT 1 FROM public.recording r WHERE r.id=p_id) THEN RETURN false; END IF;
    PERFORM braindump.require_recording(p_token,p_id);
    RETURN braindump.remove_recording(p_id);
END;
$$;
REVOKE ALL ON FUNCTION braindump.delete_recording(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.delete_recording(text,uuid) TO bd_web;

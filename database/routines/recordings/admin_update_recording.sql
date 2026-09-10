-- Admin content edit. No owner/path/state editing; transitions remain worker commands.
CREATE OR REPLACE FUNCTION braindump.admin_update_recording(p_token text, p_id uuid, p_title text, p_text text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    IF p_title IS NULL OR length(p_title)>255 THEN RAISE EXCEPTION 'invalid_recording' USING ERRCODE='22023'; END IF;
    UPDATE public.recording SET title=p_title,transcription=p_text,updated_at=clock_timestamp() AT TIME ZONE 'UTC' WHERE id=p_id;
    IF NOT FOUND THEN RAISE EXCEPTION 'recording_not_found' USING ERRCODE='P0002'; END IF;
    PERFORM braindump.schedule_search(p_id);
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_update_recording(text,uuid,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_update_recording(text,uuid,text,text) TO bd_web;

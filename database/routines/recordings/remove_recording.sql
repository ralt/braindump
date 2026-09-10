-- Private deletion after caller authorization. Retain external intent before cascading domain rows; quota receipts survive.
CREATE OR REPLACE FUNCTION braindump.remove_recording(p_id uuid)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_path text;
BEGIN
    SELECT r.audio_file_path INTO v_path FROM public.recording r WHERE r.id=p_id FOR UPDATE;
    IF NOT FOUND THEN RETURN false; END IF;
    PERFORM braindump.schedule_effect('delete_audio',v_path);
    DELETE FROM public.recording WHERE id=p_id;
    PERFORM braindump.schedule_search(p_id);
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.remove_recording(uuid) FROM PUBLIC;

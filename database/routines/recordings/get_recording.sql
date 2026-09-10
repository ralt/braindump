-- Protected current recording read; named fields remain independent of future table columns.
CREATE OR REPLACE FUNCTION braindump.get_recording(p_token text, p_id uuid)
RETURNS TABLE(id uuid,owner_id uuid,title text,audio_file_path text,mime_type text,file_size_bytes bigint,duration_seconds integer,status text,transcription text,error_message text,created_at timestamp,updated_at timestamp) LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token);
BEGIN
    RETURN QUERY SELECT r.id,r.owner_id,r.title::text,r.audio_file_path::text,r.mime_type::text,r.file_size_bytes::bigint,r.duration_seconds,r.status::text,r.transcription,r.error_message,r.created_at,r.updated_at FROM public.recording r WHERE r.id=p_id AND r.owner_id=v_actor;
    IF NOT FOUND THEN RAISE EXCEPTION 'recording_not_found' USING ERRCODE='P0002'; END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.get_recording(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.get_recording(text,uuid) TO bd_web;

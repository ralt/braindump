-- Explicit admin read across owners; roles checked in DB at every call.
CREATE OR REPLACE FUNCTION braindump.admin_list_recordings(p_token text)
RETURNS TABLE(id uuid,owner_id uuid,title text,audio_file_path text,mime_type text,file_size_bytes bigint,duration_seconds integer,status text,transcription text,error_message text,created_at timestamp,updated_at timestamp) LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.read_admin(p_token);
    RETURN QUERY SELECT r.id,r.owner_id,r.title::text,r.audio_file_path::text,r.mime_type::text,r.file_size_bytes::bigint,r.duration_seconds,r.status::text,r.transcription,r.error_message,r.created_at,r.updated_at FROM public.recording r ORDER BY r.created_at DESC,r.id DESC;
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_list_recordings(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_list_recordings(text) TO bd_web;

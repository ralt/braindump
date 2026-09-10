-- Worker read for publishing current state and external search reconciliation. No user credential access.
CREATE OR REPLACE FUNCTION braindump.worker_get_recording(p_id uuid)
RETURNS TABLE(id uuid,owner_id uuid,title text,audio_file_path text,mime_type text,file_size_bytes bigint,duration_seconds integer,status text,transcription text,error_message text,created_at timestamp,updated_at timestamp) LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY SELECT r.id,r.owner_id,r.title::text,r.audio_file_path::text,r.mime_type::text,r.file_size_bytes::bigint,r.duration_seconds,r.status::text,r.transcription,r.error_message,r.created_at,r.updated_at FROM public.recording r WHERE r.id=p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.worker_get_recording(uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.worker_get_recording(uuid) TO bd_worker;

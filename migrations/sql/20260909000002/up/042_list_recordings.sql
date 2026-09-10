-- Owner-only list/search, with stable ordering and ranking preserved. Snapshot authorization, explicit pagination bounds.
CREATE OR REPLACE FUNCTION braindump.list_recordings(p_token text, p_query text, p_limit integer, p_offset integer)
RETURNS TABLE(id uuid,owner_id uuid,title text,audio_file_path text,mime_type text,file_size_bytes bigint,duration_seconds integer,status text,transcription text,error_message text,created_at timestamp,updated_at timestamp,total bigint) LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token); v_query tsquery;
BEGIN
    IF p_limit IS NULL OR p_limit NOT BETWEEN 1 AND 1000 OR p_offset IS NULL OR p_offset<0 THEN RAISE EXCEPTION 'invalid_page' USING ERRCODE='22023'; END IF;
    IF coalesce(p_query,'')='' THEN
        -- Count on the owner index; only fetch/hydrate the requested page of wide recording rows.
        RETURN QUERY SELECT r.id,r.owner_id,r.title::text,r.audio_file_path::text,r.mime_type::text,r.file_size_bytes::bigint,r.duration_seconds,r.status::text,r.transcription,r.error_message,r.created_at,r.updated_at,
          (SELECT count(*) FROM public.recording c WHERE c.owner_id=v_actor)
          FROM public.recording r WHERE r.owner_id=v_actor
          ORDER BY r.created_at DESC,r.id DESC LIMIT p_limit OFFSET p_offset;
        RETURN;
    END IF;
    v_query := websearch_to_tsquery('english',p_query);
    RETURN QUERY SELECT r.id,r.owner_id,r.title::text,r.audio_file_path::text,r.mime_type::text,r.file_size_bytes::bigint,r.duration_seconds,r.status::text,r.transcription,r.error_message,r.created_at,r.updated_at, count(*) OVER() FROM public.recording r
      WHERE r.owner_id=v_actor AND r.search_vector @@ v_query
      ORDER BY ts_rank(r.search_vector,v_query) DESC,r.created_at DESC,r.id DESC
      LIMIT p_limit OFFSET p_offset;
END;
$$;
REVOKE ALL ON FUNCTION braindump.list_recordings(text,text,integer,integer) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.list_recordings(text,text,integer,integer) TO bd_web;

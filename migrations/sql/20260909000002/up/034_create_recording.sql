-- Atomic metadata, quota and receipt insertion. User lock serializes concurrent uploads. Same request replays; conflicting/deleted IDs never resurrect.
CREATE OR REPLACE FUNCTION braindump.create_recording(p_token text, p_id uuid, p_title text, p_path text, p_mime text, p_bytes bigint, p_duration integer, p_checksum text)
RETURNS TABLE(id uuid,status text,created boolean) LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    v_actor uuid := braindump.require_actor(p_token);
    v_charge bigint;
    v_fingerprint bytea;
    v_receipt braindump.recording_usage%ROWTYPE;
BEGIN
    IF p_id IS NULL OR p_title IS NULL OR length(btrim(p_title))>255 OR p_path IS DISTINCT FROM p_id::text || '.webm'
      OR p_checksum IS NULL OR p_checksum !~ '^[0-9a-f]{64}$' OR p_mime IS NULL OR length(p_mime) NOT BETWEEN 1 AND 100 OR p_bytes IS NULL OR p_bytes NOT BETWEEN 0 AND 25165824 THEN
        RAISE EXCEPTION 'invalid_recording' USING ERRCODE='22023';
    END IF;
    v_charge:=braindump.recording_charge_seconds(p_bytes,coalesce(p_duration,0));
    v_fingerprint:=public.digest(jsonb_build_array(btrim(p_title),p_path,p_mime,p_bytes,p_duration,p_checksum)::text,'sha256');
    SELECT * INTO v_receipt FROM braindump.recording_usage u WHERE u.recording_id=p_id;
    IF FOUND THEN
        IF v_receipt.user_id<>v_actor OR v_receipt.payload_fingerprint<>v_fingerprint THEN
            RAISE EXCEPTION 'request_conflict' USING ERRCODE='23505';
        END IF;
        RETURN QUERY SELECT p_id,coalesce((SELECT r.status::text FROM public.recording r WHERE r.id=p_id),'deleted'),false;
        RETURN;
    END IF;
    IF v_charge>braindump.quota_remaining_at(v_actor,clock_timestamp()) THEN RAISE EXCEPTION 'recording_quota_exceeded' USING ERRCODE='P0001'; END IF;
    INSERT INTO public.recording(id,owner_id,title,audio_file_path,mime_type,file_size_bytes,duration_seconds,status,created_at,updated_at)
      VALUES(p_id,v_actor,btrim(p_title),p_path,p_mime,p_bytes,p_duration,'pending',clock_timestamp() AT TIME ZONE 'UTC',clock_timestamp() AT TIME ZONE 'UTC');
    INSERT INTO braindump.recording_usage VALUES(p_id,v_actor,clock_timestamp(),v_charge,v_fingerprint);
    PERFORM braindump.schedule_search(p_id);
    PERFORM pg_notify('braindump_work','');
    RETURN QUERY SELECT p_id,'pending'::text,true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.create_recording(text,uuid,text,text,text,bigint,integer,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.create_recording(text,uuid,text,text,text,bigint,integer,text) TO bd_web;

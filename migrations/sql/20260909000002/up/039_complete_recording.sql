-- Token-matched completion and durable cleanup in one transaction. Blank transcript retains audio; stale attempts cannot modify state.
CREATE OR REPLACE FUNCTION braindump.complete_recording(p_id uuid, p_attempt uuid, p_text text, p_title text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_path text;
BEGIN
    IF p_text IS NULL THEN RAISE EXCEPTION 'invalid_transcription' USING ERRCODE='22023'; END IF;
    UPDATE public.recording SET status='completed',transcription=p_text,error_message=NULL,
      title=CASE WHEN title='' THEN left(coalesce(p_title,''),255) ELSE title END,
      attempt_token=NULL,attempt_deadline=NULL,updated_at=clock_timestamp() AT TIME ZONE 'UTC'
      WHERE id=p_id AND status='transcribing' AND attempt_token=p_attempt AND attempt_deadline>clock_timestamp()
      RETURNING audio_file_path INTO v_path;
    IF NOT FOUND THEN RETURN false; END IF;
    IF btrim(p_text)<>'' THEN PERFORM braindump.schedule_effect('delete_audio',v_path); END IF;
    PERFORM braindump.schedule_search(p_id);
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.complete_recording(uuid,uuid,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.complete_recording(uuid,uuid,text,text) TO bd_worker;

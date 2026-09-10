-- Token-matched failure preserves audio. Late failure cannot overwrite a newer completion.
CREATE OR REPLACE FUNCTION braindump.fail_recording(p_id uuid, p_attempt uuid, p_error text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    UPDATE public.recording SET status='failed',error_message=left(p_error,4096),attempt_token=NULL,attempt_deadline=NULL,
      updated_at=clock_timestamp() AT TIME ZONE 'UTC'
      WHERE id=p_id AND status='transcribing' AND attempt_token=p_attempt AND attempt_deadline>clock_timestamp();
    IF NOT FOUND THEN RETURN false; END IF;
    PERFORM braindump.schedule_search(p_id);
    RETURN true;
END;
$$;
REVOKE ALL ON FUNCTION braindump.fail_recording(uuid,uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.fail_recording(uuid,uuid,text) TO bd_worker;

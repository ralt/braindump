-- Owner-only failed-to-pending transition. Retry on a different state fails; wakeups are hints.
CREATE OR REPLACE FUNCTION braindump.retry_recording(p_token text, p_id uuid)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_recording(p_token,p_id);
    UPDATE public.recording SET status='pending',error_message=NULL,next_dispatch_at=clock_timestamp(),updated_at=clock_timestamp() AT TIME ZONE 'UTC'
      WHERE id=p_id AND status='failed';
    IF NOT FOUND THEN RAISE EXCEPTION 'recording_not_failed' USING ERRCODE='55000'; END IF;
    PERFORM braindump.schedule_search(p_id);
    PERFORM pg_notify('braindump_work','');
END;
$$;
REVOKE ALL ON FUNCTION braindump.retry_recording(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.retry_recording(text,uuid) TO bd_web;

-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.record_dispatched(p_id uuid)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    UPDATE public.recording SET next_dispatch_at=clock_timestamp()+interval '60 seconds'
      WHERE id=p_id AND (status='pending' OR (status='transcribing' AND attempt_deadline<clock_timestamp()));
END;
$$;
REVOKE ALL ON FUNCTION braindump.record_dispatched(uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.record_dispatched(uuid) TO bd_worker;

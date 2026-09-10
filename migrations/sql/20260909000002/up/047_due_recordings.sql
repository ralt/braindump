-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.due_recordings()
RETURNS TABLE(id uuid) LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY SELECT r.id FROM public.recording r WHERE r.next_dispatch_at<=clock_timestamp()
      AND (r.status='pending' OR (r.status='transcribing' AND r.attempt_deadline<clock_timestamp()))
      ORDER BY r.next_dispatch_at,r.id LIMIT 50;
END;
$$;
REVOKE ALL ON FUNCTION braindump.due_recordings() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.due_recordings() TO bd_worker;

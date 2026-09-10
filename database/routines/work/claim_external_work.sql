-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.claim_external_work()
RETURNS TABLE(id uuid,kind text,target text,claim_token uuid,generation bigint) LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY UPDATE braindump.external_work w SET claim_token=gen_random_uuid(),claim_deadline=clock_timestamp()+interval '2 minutes',attempt_count=w.attempt_count+1
      WHERE w.id=(SELECT q.id FROM braindump.external_work q WHERE q.due_at<=clock_timestamp()
        AND (q.claim_deadline IS NULL OR q.claim_deadline<clock_timestamp()) ORDER BY q.due_at,q.id FOR UPDATE SKIP LOCKED LIMIT 1)
      RETURNING w.id,w.kind,w.target,w.claim_token,w.generation;
END;
$$;
REVOKE ALL ON FUNCTION braindump.claim_external_work() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.claim_external_work() TO bd_worker;

-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.finish_external_work(p_id uuid, p_token uuid, p_generation bigint, p_error text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM w.id FROM braindump.external_work w WHERE w.id=p_id AND w.claim_token=p_token AND w.claim_deadline>clock_timestamp() FOR UPDATE;
    IF NOT FOUND THEN RETURN; END IF;
    IF p_error IS NULL THEN
        DELETE FROM braindump.external_work WHERE id=p_id AND generation=p_generation;
        IF FOUND THEN RETURN; END IF;
        UPDATE braindump.external_work SET claim_token=NULL,claim_deadline=NULL,due_at=clock_timestamp(),last_error=NULL WHERE id=p_id;
    ELSE
        UPDATE braindump.external_work SET claim_token=NULL,claim_deadline=NULL,
          due_at=clock_timestamp()+make_interval(secs=>least(3600,power(2,least(attempt_count,12)))::integer),last_error=left(p_error,4096) WHERE id=p_id;
    END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.finish_external_work(uuid,uuid,bigint,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.finish_external_work(uuid,uuid,bigint,text) TO bd_worker;

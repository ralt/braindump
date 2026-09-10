-- Explicit worker reindex command; FTS is transactional, external work uses the durable outbox.
CREATE OR REPLACE FUNCTION braindump.reindex_search()
RETURNS bigint LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path=pg_catalog,pg_temp
AS $$
DECLARE v_count bigint;
BEGIN
    UPDATE public.recording SET title=title;
    GET DIAGNOSTICS v_count=ROW_COUNT;
    IF (SELECT external_search FROM braindump.configuration) THEN
        INSERT INTO braindump.external_work(dedupe_key,kind,target)
          SELECT 'sync_search:' || r.id::text,'sync_search',r.id::text FROM public.recording r
          ON CONFLICT(dedupe_key) DO UPDATE SET generation=external_work.generation+1,due_at=clock_timestamp();
        PERFORM pg_notify('braindump_work','');
    END IF;
    RETURN v_count;
END;
$$;
REVOKE ALL ON FUNCTION braindump.reindex_search() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.reindex_search() TO bd_worker;

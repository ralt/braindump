-- Worker deployment/startup command. Changes external-search intent before serving new requests.
CREATE OR REPLACE FUNCTION braindump.configure_search(p_external boolean)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path=pg_catalog,pg_temp
AS $$
BEGIN
    IF p_external IS NULL THEN RAISE EXCEPTION 'invalid_search_configuration' USING ERRCODE='22023'; END IF;
    UPDATE braindump.configuration SET external_search=p_external WHERE external_search IS DISTINCT FROM p_external;
    IF FOUND AND p_external THEN
        INSERT INTO braindump.external_work(dedupe_key,kind,target)
          SELECT 'sync_search:' || r.id::text,'sync_search',r.id::text FROM public.recording r
          ON CONFLICT(dedupe_key) DO UPDATE SET generation=external_work.generation+1,due_at=clock_timestamp();
    END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.configure_search(boolean) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.configure_search(boolean) TO bd_worker;

-- Private: PostgreSQL FTS needs no outbox; external indexing is enabled by provisioning configuration.
CREATE OR REPLACE FUNCTION braindump.schedule_search(p_recording uuid)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF (SELECT external_search FROM braindump.configuration) THEN
        PERFORM braindump.schedule_effect('sync_search',p_recording::text);
    END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.schedule_search(uuid) FROM PUBLIC;

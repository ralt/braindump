-- Worker-only reconciliation command. No HTTP access; short transaction, bounded batches.
CREATE OR REPLACE FUNCTION braindump.purge_auth_sessions()
RETURNS bigint LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_count bigint;
BEGIN
    DELETE FROM braindump.auth_session WHERE id IN (SELECT s.id FROM braindump.auth_session s
      WHERE s.expires_at<clock_timestamp()-interval '7 days' OR s.revoked_at<clock_timestamp()-interval '7 days'
      ORDER BY s.expires_at LIMIT 500);
    GET DIAGNOSTICS v_count=ROW_COUNT;
    RETURN v_count;
END;
$$;
REVOKE ALL ON FUNCTION braindump.purge_auth_sessions() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.purge_auth_sessions() TO bd_worker;

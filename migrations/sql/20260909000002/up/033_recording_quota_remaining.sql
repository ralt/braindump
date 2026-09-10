-- Advisory snapshot quota read, without locks. Creation separately rechecks after its actor lock.
CREATE OR REPLACE FUNCTION braindump.recording_quota_remaining(p_token text)
RETURNS bigint LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token);
BEGIN
    RETURN braindump.quota_remaining_at(v_actor,statement_timestamp());
END;
$$;
REVOKE ALL ON FUNCTION braindump.recording_quota_remaining(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.recording_quota_remaining(text) TO bd_web;

-- Purpose: abuse-ceiling charge for an accepted upload, without consulting mutable rows.
-- Contract: bytes >= 0; reported seconds in [0, 86400]; NULL is invalid (SQLSTATE 22023).
-- Permissions: pure invoker function. No locks. Identical inputs always return the same charge.
CREATE OR REPLACE FUNCTION braindump.recording_charge_seconds(p_bytes bigint, p_reported_seconds integer)
RETURNS bigint
LANGUAGE plpgsql IMMUTABLE PARALLEL SAFE
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF p_bytes IS NULL OR p_bytes < 0 OR p_reported_seconds IS NULL
       OR p_reported_seconds < 0 OR p_reported_seconds > 86400 THEN
        RAISE EXCEPTION 'invalid_recording_duration' USING ERRCODE = '22023';
    END IF;
    RETURN greatest(p_reported_seconds::bigint, p_bytes / 40000 + CASE WHEN p_bytes % 40000 > 0 THEN 1 ELSE 0 END);
END;
$$;

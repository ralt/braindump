-- Private deterministic quota aggregate. Actor is already validated by its caller.
-- Reads use statement time; mutations capture time after acquiring the actor lock.
CREATE OR REPLACE FUNCTION braindump.quota_remaining_at(p_user uuid, p_at timestamptz)
RETURNS bigint LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN greatest(0,86400-(SELECT coalesce(sum(u.charged_seconds),0) FROM braindump.recording_usage u
      WHERE u.user_id=p_user AND u.accepted_at>=p_at-interval '24 hours'));
END;
$$;
REVOKE ALL ON FUNCTION braindump.quota_remaining_at(uuid,timestamptz) FROM PUBLIC;

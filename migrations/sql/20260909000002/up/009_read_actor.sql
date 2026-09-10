-- Private snapshot authorization for reads. Mutations still use require_actor and its lock.
CREATE OR REPLACE FUNCTION braindump.read_actor(p_token text)
RETURNS uuid LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN (SELECT s.id FROM braindump.resolve_session(p_token) s);
END;
$$;
REVOKE ALL ON FUNCTION braindump.read_actor(text) FROM PUBLIC;

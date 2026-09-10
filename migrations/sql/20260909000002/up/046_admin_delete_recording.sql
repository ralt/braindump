-- Explicit admin delete uses the same private deletion and cleanup contract.
CREATE OR REPLACE FUNCTION braindump.admin_delete_recording(p_token text, p_id uuid)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    RETURN braindump.remove_recording(p_id);
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_delete_recording(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_delete_recording(text,uuid) TO bd_web;

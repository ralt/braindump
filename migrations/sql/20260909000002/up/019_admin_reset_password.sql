-- Admin token required on every call. Never available through an actor UUID assertion.
CREATE OR REPLACE FUNCTION braindump.admin_reset_password(p_token text, p_user uuid, p_password text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    PERFORM braindump.reset_user_password(p_user,p_password);
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_reset_password(text,uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_reset_password(text,uuid,text) TO bd_web;

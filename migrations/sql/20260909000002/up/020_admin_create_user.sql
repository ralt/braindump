-- Admin creation uses the same private provisioning policy; duplicate email/ID fails instead of overwriting.
CREATE OR REPLACE FUNCTION braindump.admin_create_user(p_token text, p_id uuid, p_email text, p_password text, p_name text, p_admin boolean)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    RETURN braindump.provision_user(p_id,p_email,p_password,p_name,p_admin);
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_create_user(text,uuid,text,text,text,boolean) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_create_user(text,uuid,text,text,text,boolean) TO bd_web;

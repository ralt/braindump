-- Provisioning connection only. Never granted to web/provider/worker roles.
-- Unique email conflicts fail with 23505. Password policy shared with reset/change.
CREATE OR REPLACE FUNCTION braindump.provision_user(p_id uuid, p_email text, p_password text, p_display_name text, p_admin boolean DEFAULT false)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF p_email IS NULL OR length(p_email) NOT BETWEEN 3 AND 180 OR position('@' IN p_email) = 0
       OR p_display_name IS NULL OR length(btrim(p_display_name)) NOT BETWEEN 1 AND 255 OR p_admin IS NULL THEN
        RAISE EXCEPTION 'invalid_profile' USING ERRCODE = '22023';
    END IF;
    INSERT INTO public."user"(id, email, password, display_name, roles, created_at)
    VALUES (p_id, p_email, braindump.hash_password(p_password), btrim(p_display_name),
        CASE WHEN p_admin THEN '["ROLE_ADMIN"]'::json ELSE '[]'::json END, clock_timestamp() AT TIME ZONE 'UTC');
    RETURN p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.provision_user(uuid,text,text,text,boolean) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.provision_user(uuid,text,text,text,boolean) TO bd_provision;

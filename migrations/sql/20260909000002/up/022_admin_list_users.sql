-- Protected admin listing with named public columns. No credential hashes/ciphertext returned.
CREATE OR REPLACE FUNCTION braindump.admin_list_users(p_token text)
RETURNS TABLE(id uuid,email text,display_name text,roles jsonb,enabled boolean,created_at timestamp,oidc_issuer text,oidc_subject text) LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.read_admin(p_token);
    RETURN QUERY SELECT u.id,u.email::text,u.display_name::text,u.roles::jsonb,u.enabled,u.created_at,u.oidc_issuer,u.oidc_subject::text
      FROM public."user" u ORDER BY u.created_at,u.id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_list_users(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_list_users(text) TO bd_web;

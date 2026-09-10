-- Admin edits/revocation are atomic; ownership unchanged. Normal account removal is disablement, preserving recordings.
CREATE OR REPLACE FUNCTION braindump.admin_update_user(p_token text, p_id uuid, p_email text, p_name text, p_admin boolean, p_enabled boolean)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    IF p_email IS NULL OR length(p_email) NOT BETWEEN 3 AND 180 OR position('@' IN p_email)=0
        OR p_name IS NULL OR length(btrim(p_name)) NOT BETWEEN 1 AND 255 OR p_admin IS NULL OR p_enabled IS NULL THEN
        RAISE EXCEPTION 'invalid_profile' USING ERRCODE='22023';
    END IF;
    PERFORM u.id FROM public."user" u WHERE u.id=p_id FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'user_not_found' USING ERRCODE='P0002'; END IF;
    UPDATE public."user" SET email=p_email, display_name=btrim(p_name), enabled=p_enabled,
        roles=CASE WHEN p_admin THEN '["ROLE_ADMIN"]'::json ELSE '[]'::json END,
        credential_revision=credential_revision+1 WHERE id=p_id;
    UPDATE braindump.auth_session SET revoked_at=coalesce(revoked_at,clock_timestamp()) WHERE user_id=p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_update_user(text,uuid,text,text,boolean,boolean) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_update_user(text,uuid,text,text,boolean,boolean) TO bd_web;

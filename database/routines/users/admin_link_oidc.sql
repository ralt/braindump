-- Explicit administrator identity link; never links by email. Unique issuer/subject rejects conflicts; revokes sessions.
CREATE OR REPLACE FUNCTION braindump.admin_link_oidc(p_token text, p_user uuid, p_issuer text, p_subject text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.require_admin(p_token);
    IF p_issuer IS NULL OR length(p_issuer) NOT BETWEEN 1 AND 2048 OR p_subject IS NULL OR length(p_subject) NOT BETWEEN 1 AND 255 THEN
        RAISE EXCEPTION 'invalid_identity' USING ERRCODE='22023';
    END IF;
    UPDATE public."user" SET oidc_issuer=p_issuer,oidc_subject=p_subject,credential_revision=credential_revision+1 WHERE id=p_user;
    IF NOT FOUND THEN RAISE EXCEPTION 'user_not_found' USING ERRCODE='P0002'; END IF;
    UPDATE braindump.auth_session SET revoked_at=coalesce(revoked_at,clock_timestamp()) WHERE user_id=p_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.admin_link_oidc(text,uuid,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.admin_link_oidc(text,uuid,text,text) TO bd_web;

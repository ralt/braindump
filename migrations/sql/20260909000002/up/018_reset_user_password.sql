-- Provisioning role only, also called privately by admin reset. Locks target; all sessions revoked atomically.
CREATE OR REPLACE FUNCTION braindump.reset_user_password(p_user uuid, p_password text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM u.id FROM public."user" u WHERE u.id=p_user FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'user_not_found' USING ERRCODE='P0002'; END IF;
    UPDATE public."user" SET password=braindump.hash_password(p_password), credential_revision=credential_revision+1 WHERE id=p_user;
    UPDATE braindump.auth_session SET revoked_at=coalesce(revoked_at,clock_timestamp()) WHERE user_id=p_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.reset_user_password(uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.reset_user_password(uuid,text) TO bd_provision;

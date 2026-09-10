-- Web logout. Unknown/already revoked tokens are harmless; logout needs no live login.
-- Lock user before session to match authentication/reset lock order.
CREATE OR REPLACE FUNCTION braindump.revoke_session(p_token text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid;
BEGIN
    SELECT s.user_id INTO v_user FROM braindump.auth_session s WHERE s.token_digest = public.digest(p_token, 'sha256');
    PERFORM u.id FROM public."user" u WHERE u.id = v_user FOR UPDATE;
    UPDATE braindump.auth_session s SET revoked_at = coalesce(s.revoked_at, clock_timestamp())
      WHERE s.token_digest = public.digest(p_token, 'sha256');
END;
$$;
REVOKE ALL ON FUNCTION braindump.revoke_session(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.revoke_session(text) TO bd_web;

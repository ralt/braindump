-- Private authorization helper; callers hold this user lock through their transaction.
-- Lock order: user, recording, chat, turn. Serializes revocation with accepted operations.
-- Invalid/expired/revoked tokens all raise 28000 invalid_session. No caller-selected identity.
CREATE OR REPLACE FUNCTION braindump.require_actor(p_token text)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    v_user uuid;
BEGIN
    IF p_token IS NULL OR length(p_token) <> 64 THEN
        RAISE EXCEPTION 'invalid_session' USING ERRCODE = '28000';
    END IF;
    SELECT s.user_id INTO v_user
      FROM braindump.auth_session s
      WHERE s.token_digest = public.digest(p_token, 'sha256');
    IF v_user IS NULL THEN
        RAISE EXCEPTION 'invalid_session' USING ERRCODE = '28000';
    END IF;
    PERFORM u.id FROM public."user" u WHERE u.id = v_user FOR UPDATE;
    IF NOT EXISTS (
        SELECT 1 FROM braindump.auth_session s JOIN public."user" u ON u.id = s.user_id
        WHERE s.token_digest = public.digest(p_token, 'sha256')
          AND u.enabled AND u.credential_revision = s.credential_revision
          AND s.revoked_at IS NULL AND s.expires_at > clock_timestamp()
    ) THEN
        RAISE EXCEPTION 'invalid_session' USING ERRCODE = '28000';
    END IF;
    RETURN v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.require_actor(text) FROM PUBLIC;

-- Protected web read. Returns explicit public account fields, never hashes or ciphertext.
-- Read authorization and data share the calling statement snapshot; no row locks.
CREATE OR REPLACE FUNCTION braindump.resolve_session(p_token text)
RETURNS TABLE(id uuid, email text, display_name text, roles jsonb, has_ai_key boolean, ai_provider text, created_at timestamp)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY SELECT u.id, u.email::text, u.display_name::text, u.roles::jsonb,
        u.encrypted_ai_api_key IS NOT NULL, u.ai_provider::text, u.created_at
        FROM braindump.auth_session s JOIN public."user" u ON u.id=s.user_id
        WHERE length(p_token)=64 AND s.token_digest=public.digest(p_token,'sha256')
          AND u.enabled AND u.credential_revision=s.credential_revision
          AND s.revoked_at IS NULL AND s.expires_at>statement_timestamp();
    IF NOT FOUND THEN RAISE EXCEPTION 'invalid_session' USING ERRCODE='28000'; END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.resolve_session(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.resolve_session(text) TO bd_web;

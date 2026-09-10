-- Web stores ciphertext produced by Vault/local encryption. No key custody in PostgreSQL.
-- Locks actor; explicit NULL clears a key. Repeated identical updates are harmless.
CREATE OR REPLACE FUNCTION braindump.set_ai_credentials(p_token text, p_provider text, p_ciphertext text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.require_actor(p_token);
BEGIN
    IF p_provider IS NULL OR p_provider NOT IN ('anthropic', 'openai', 'mistral', 'groq', 'deepseek', 'google', 'xai', 'openrouter') THEN
        RAISE EXCEPTION 'invalid_provider' USING ERRCODE = '22023';
    END IF;
    IF p_ciphertext IS NOT NULL AND (length(p_ciphertext) = 0 OR octet_length(p_ciphertext) > 16384) THEN
        RAISE EXCEPTION 'invalid_ciphertext' USING ERRCODE = '22023';
    END IF;
    UPDATE public."user" SET ai_provider = p_provider, encrypted_ai_api_key = p_ciphertext WHERE id = v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.set_ai_credentials(text,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.set_ai_credentials(text,text,text) TO bd_web;

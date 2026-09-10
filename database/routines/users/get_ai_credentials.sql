-- Provider adapter only. Validated actor's ciphertext; PHP asks Vault to decrypt it.
-- Authorization and credentials use one statement snapshot without locking the user.
CREATE OR REPLACE FUNCTION braindump.get_ai_credentials(p_token text)
RETURNS TABLE(provider text, ciphertext text)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.read_actor(p_token);
BEGIN
    RETURN QUERY SELECT u.ai_provider::text, u.encrypted_ai_api_key FROM public."user" u WHERE u.id = v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.get_ai_credentials(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.get_ai_credentials(text) TO bd_provider;

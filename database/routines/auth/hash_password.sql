-- Private password policy and pgcrypto bcrypt hashing. No locks; each result has a fresh salt.
-- 22023 invalid_password: 8..72 UTF-8 bytes. Never expose this result to ordinary clients.
CREATE OR REPLACE FUNCTION braindump.hash_password(p_password text)
RETURNS text LANGUAGE plpgsql VOLATILE
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    IF p_password IS NULL OR octet_length(p_password) NOT BETWEEN 8 AND 72 THEN
        RAISE EXCEPTION 'invalid_password' USING ERRCODE = '22023';
    END IF;
    RETURN public.crypt(p_password, public.gen_salt('bf', 12));
END;
$$;
REVOKE ALL ON FUNCTION braindump.hash_password(text) FROM PUBLIC;

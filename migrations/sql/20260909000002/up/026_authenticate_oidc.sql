-- OIDC adapter role ONLY, after PHP verifies signature, issuer, audience, nonce and subject. DB never trusts web identity assertions.
CREATE OR REPLACE FUNCTION braindump.authenticate_oidc(p_issuer text, p_subject text, p_email text, p_name text)
RETURNS TABLE(auth_token text,expires_at timestamptz) LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid;
BEGIN
    IF p_issuer IS NULL OR length(p_issuer) NOT BETWEEN 1 AND 2048 OR p_subject IS NULL OR length(p_subject) NOT BETWEEN 1 AND 255
        OR p_email IS NULL OR length(p_email) NOT BETWEEN 3 AND 180 OR position('@' IN p_email)=0
        OR p_name IS NULL OR length(btrim(p_name)) NOT BETWEEN 1 AND 255 THEN
        RAISE EXCEPTION 'invalid_identity' USING ERRCODE='22023';
    END IF;
    -- Serialize first logins for this externally verified identity, including absent rows.
    PERFORM pg_advisory_xact_lock(hashtextextended(p_issuer || chr(31) || p_subject,0));
    SELECT u.id INTO v_user FROM public."user" u WHERE u.oidc_issuer=p_issuer AND u.oidc_subject=p_subject FOR UPDATE;
    IF v_user IS NULL THEN
        -- Email uniqueness deliberately rejects auto-linking to an existing password account.
        v_user := gen_random_uuid();
        INSERT INTO public."user"(id,email,display_name,roles,created_at,oidc_issuer,oidc_subject)
          VALUES(v_user,p_email,btrim(p_name),'[]',clock_timestamp() AT TIME ZONE 'UTC',p_issuer,p_subject);
    ELSE
        UPDATE public."user" SET display_name=btrim(p_name) WHERE id=v_user;
    END IF;
    RETURN QUERY SELECT s.auth_token,s.expires_at FROM braindump.issue_session(v_user,'oidc') s;
END;
$$;
REVOKE ALL ON FUNCTION braindump.authenticate_oidc(text,text,text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.authenticate_oidc(text,text,text,text) TO bd_oidc;

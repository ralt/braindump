-- Own-profile command; actor validation locks user. Repeated same value is harmless.
CREATE OR REPLACE FUNCTION braindump.update_user_profile(p_token text, p_display_name text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_user uuid := braindump.require_actor(p_token);
BEGIN
    IF p_display_name IS NULL OR length(btrim(p_display_name)) NOT BETWEEN 1 AND 255 THEN
        RAISE EXCEPTION 'invalid_profile' USING ERRCODE = '22023';
    END IF;
    UPDATE public."user" SET display_name = btrim(p_display_name) WHERE id = v_user;
END;
$$;
REVOKE ALL ON FUNCTION braindump.update_user_profile(text,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.update_user_profile(text,text) TO bd_web;

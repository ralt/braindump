-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.delete_skill(p_token text, p_id uuid)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_actor(p_token);
BEGIN
    DELETE FROM public.skill WHERE id=p_id AND user_id=v_actor;
    IF NOT FOUND THEN RAISE EXCEPTION 'skill_not_found' USING ERRCODE='P0002'; END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.delete_skill(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.delete_skill(text,uuid) TO bd_web;

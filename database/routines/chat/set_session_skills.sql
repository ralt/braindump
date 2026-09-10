-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.set_session_skills(p_token text, p_id uuid, p_skills jsonb)
RETURNS jsonb LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_chat(p_token,p_id); v_result jsonb;
BEGIN
    IF p_skills IS NULL OR jsonb_typeof(p_skills)<>'array' THEN RAISE EXCEPTION 'invalid_skills' USING ERRCODE='22023'; END IF;
    DELETE FROM public.ai_session_skill WHERE ai_session_id=p_id;
    INSERT INTO public.ai_session_skill(ai_session_id,skill_id)
      SELECT p_id,k.id FROM public.skill k WHERE k.user_id=v_actor AND k.id::text IN (SELECT jsonb_array_elements_text(p_skills));
    SELECT coalesce(jsonb_agg(l.skill_id ORDER BY l.skill_id),'[]') INTO v_result FROM public.ai_session_skill l WHERE l.ai_session_id=p_id;
    RETURN v_result;
END;
$$;
REVOKE ALL ON FUNCTION braindump.set_session_skills(text,uuid,jsonb) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.set_session_skills(text,uuid,jsonb) TO bd_web;

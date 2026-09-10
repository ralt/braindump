-- Protected read: authorization and data use one statement snapshot, without row locks.
CREATE OR REPLACE FUNCTION braindump.get_ai_session(p_token text, p_id uuid)
RETURNS TABLE(id uuid,recording_id uuid,title text,created_at timestamp,messages jsonb,skills jsonb) LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    PERFORM braindump.read_chat_owner(p_token,p_id);
    RETURN QUERY SELECT s.id,s.recording_id,s.title::text,s.created_at,
      coalesce((SELECT jsonb_agg(jsonb_build_object('id',m.id,'role',m.role,'content',m.content,'created_at',m.created_at) ORDER BY m.sequence) FROM public.ai_message m WHERE m.session_id=s.id),'[]'),
      coalesce((SELECT jsonb_agg(jsonb_build_object('id',k.id,'name',k.name,'instructions',k.instructions,'created_at',k.created_at,'updated_at',k.updated_at) ORDER BY k.name,k.id) FROM public.ai_session_skill l JOIN public.skill k ON k.id=l.skill_id WHERE l.ai_session_id=s.id),'[]')
      FROM public.ai_session s WHERE s.id=p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.get_ai_session(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.get_ai_session(text,uuid) TO bd_web;

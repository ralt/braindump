-- User command: validates the login and current ownership inside its transaction.
CREATE OR REPLACE FUNCTION braindump.begin_ai_turn(p_token text, p_session uuid, p_request uuid, p_content text)
RETURNS TABLE(id uuid,completion_token text,user_message_id uuid,assistant_message_id uuid,state text,history jsonb,skills jsonb) LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE
    v_existing braindump.ai_turn%ROWTYPE;
    v_sequence bigint;
    v_snapshot record;
BEGIN
    PERFORM braindump.require_chat(p_token,p_session);
    IF p_content IS NULL OR btrim(p_content)='' OR octet_length(p_content)>1048576 OR p_request IS NULL THEN RAISE EXCEPTION 'invalid_message' USING ERRCODE='22023'; END IF;
    IF NOT EXISTS(SELECT 1 FROM public.ai_session s JOIN public.recording r ON r.id=s.recording_id WHERE s.id=p_session AND r.status='completed') THEN
        RAISE EXCEPTION 'recording_not_completed' USING ERRCODE='55000';
    END IF;
    SELECT * INTO v_existing FROM braindump.ai_turn t WHERE t.session_id=p_session AND t.request_id=p_request;
    IF FOUND THEN
        IF (SELECT m.content FROM public.ai_message m WHERE m.id=v_existing.user_message_id) IS DISTINCT FROM p_content THEN RAISE EXCEPTION 'request_conflict' USING ERRCODE='23505'; END IF;
        RETURN QUERY SELECT v_existing.id,NULL::text,v_existing.user_message_id,v_existing.assistant_message_id,v_existing.state,'[]'::jsonb,'[]'::jsonb;
        RETURN;
    END IF;
    IF EXISTS(SELECT 1 FROM braindump.ai_turn t WHERE t.session_id=p_session AND t.state='running') THEN RAISE EXCEPTION 'chat_busy' USING ERRCODE='55000'; END IF;
    SELECT * INTO v_snapshot FROM braindump.get_ai_session(p_token,p_session);
    history:=v_snapshot.messages || jsonb_build_array(jsonb_build_object('role','user','content',p_content));
    skills:=v_snapshot.skills;
    UPDATE public.ai_session SET next_message_sequence=next_message_sequence+2 WHERE ai_session.id=p_session RETURNING next_message_sequence INTO v_sequence;
    id:=gen_random_uuid(); user_message_id:=gen_random_uuid(); assistant_message_id:=gen_random_uuid();
    completion_token:=encode(public.gen_random_bytes(32),'hex'); state:='running';
    INSERT INTO public.ai_message(id,session_id,role,content,created_at,sequence) VALUES
      (user_message_id,p_session,'user',p_content,clock_timestamp() AT TIME ZONE 'UTC',v_sequence-1),
      (assistant_message_id,p_session,'assistant','',clock_timestamp() AT TIME ZONE 'UTC',v_sequence);
    INSERT INTO braindump.ai_turn(id,session_id,request_id,state,completion_digest,deadline,user_message_id,assistant_message_id)
      VALUES(id,p_session,p_request,state,public.digest(completion_token,'sha256'),clock_timestamp()+interval '10 minutes',user_message_id,assistant_message_id);
    RETURN NEXT;
END;
$$;
REVOKE ALL ON FUNCTION braindump.begin_ai_turn(text,uuid,uuid,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.begin_ai_turn(text,uuid,uuid,text) TO bd_web;

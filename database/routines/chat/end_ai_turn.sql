-- Private terminal transition under turn lock; preserve user input, remove only empty placeholder, invalidate completion capability.
CREATE OR REPLACE FUNCTION braindump.end_ai_turn(p_id uuid, p_state text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_message uuid;
BEGIN
    SELECT t.assistant_message_id INTO v_message FROM braindump.ai_turn t WHERE t.id=p_id FOR UPDATE;
    UPDATE braindump.ai_turn SET state=p_state,completion_digest=NULL,assistant_message_id=NULL WHERE id=p_id;
    DELETE FROM public.ai_message WHERE id=v_message AND content='';
END;
$$;
REVOKE ALL ON FUNCTION braindump.end_ai_turn(uuid,text) FROM PUBLIC;

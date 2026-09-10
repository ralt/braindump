-- Recover expired turns without another paid provider request. User messages survive; late completion is fenced.
CREATE OR REPLACE FUNCTION braindump.abandon_ai_turns()
RETURNS integer LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_id uuid; v_count integer:=0;
BEGIN
    FOR v_id IN SELECT t.id FROM braindump.ai_turn t WHERE t.state='running' AND t.deadline<=clock_timestamp() ORDER BY t.deadline LIMIT 50 FOR UPDATE SKIP LOCKED LOOP
        PERFORM braindump.end_ai_turn(v_id,'abandoned');
        v_count:=v_count+1;
    END LOOP;
    RETURN v_count;
END;
$$;
REVOKE ALL ON FUNCTION braindump.abandon_ai_turns() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.abandon_ai_turns() TO bd_worker;

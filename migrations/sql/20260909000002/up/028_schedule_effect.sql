-- Private transactional outbox; generation prevents acknowledging an effect superseded during its network call.
CREATE OR REPLACE FUNCTION braindump.schedule_effect(p_kind text, p_target text)
RETURNS void LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    INSERT INTO braindump.external_work(dedupe_key,kind,target)
      VALUES(p_kind || ':' || p_target,p_kind,p_target)
      ON CONFLICT(dedupe_key) DO UPDATE SET generation=external_work.generation+1,due_at=clock_timestamp();
    PERFORM pg_notify('braindump_work','');
END;
$$;
REVOKE ALL ON FUNCTION braindump.schedule_effect(text,text) FROM PUBLIC;

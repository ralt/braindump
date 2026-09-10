-- Protected read: authorization and data use one statement snapshot, without row locks.
CREATE OR REPLACE FUNCTION braindump.get_skill(p_token text, p_id uuid)
RETURNS TABLE(id uuid,name text,instructions text,created_at timestamp,updated_at timestamp) LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
BEGIN
    RETURN QUERY SELECT k.* FROM braindump.list_skills(p_token) k WHERE k.id=p_id;
    IF NOT FOUND THEN RAISE EXCEPTION 'skill_not_found' USING ERRCODE='P0002'; END IF;
END;
$$;
REVOKE ALL ON FUNCTION braindump.get_skill(text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.get_skill(text,uuid) TO bd_web;

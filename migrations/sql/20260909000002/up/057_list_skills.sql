-- Protected read: authorization and data use one statement snapshot, without row locks.
CREATE OR REPLACE FUNCTION braindump.list_skills(p_token text)
RETURNS TABLE(id uuid,name text,instructions text,created_at timestamp,updated_at timestamp) LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.read_actor(p_token);
BEGIN
    RETURN QUERY SELECT k.id,k.name::text,k.instructions,k.created_at,k.updated_at FROM public.skill k WHERE k.user_id=v_actor ORDER BY k.name,k.id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.list_skills(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION braindump.list_skills(text) TO bd_web;

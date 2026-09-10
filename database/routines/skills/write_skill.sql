-- Private shared skill validation. User lock serializes name uniqueness/selection; owner is immutable.
CREATE OR REPLACE FUNCTION braindump.write_skill(p_token text, p_id uuid, p_name text, p_instructions text, p_create boolean)
RETURNS uuid LANGUAGE plpgsql VOLATILE SECURITY DEFINER SET search_path = pg_catalog, pg_temp
AS $$
DECLARE v_actor uuid := braindump.require_actor(p_token);
BEGIN
    IF p_name IS NULL OR length(btrim(p_name)) NOT BETWEEN 1 AND 100 OR p_instructions IS NULL OR btrim(p_instructions)='' THEN
        RAISE EXCEPTION 'invalid_skill' USING ERRCODE='22023';
    END IF;
    IF p_create THEN
        INSERT INTO public.skill(id,user_id,name,instructions,created_at,updated_at) VALUES(p_id,v_actor,btrim(p_name),btrim(p_instructions),clock_timestamp() AT TIME ZONE 'UTC',clock_timestamp() AT TIME ZONE 'UTC');
    ELSE
        UPDATE public.skill SET name=btrim(p_name),instructions=btrim(p_instructions),updated_at=clock_timestamp() AT TIME ZONE 'UTC' WHERE id=p_id AND user_id=v_actor;
        IF NOT FOUND THEN RAISE EXCEPTION 'skill_not_found' USING ERRCODE='P0002'; END IF;
    END IF;
    RETURN p_id;
END;
$$;
REVOKE ALL ON FUNCTION braindump.write_skill(text,uuid,text,text,boolean) FROM PUBLIC;

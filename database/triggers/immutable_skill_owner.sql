-- Trigger-only identity invariant; existing chat links retain their same-owner guarantee.
CREATE OR REPLACE FUNCTION public.immutable_skill_owner()
RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,pg_temp
AS $$
BEGIN
    IF NEW.id IS DISTINCT FROM OLD.id OR NEW.user_id IS DISTINCT FROM OLD.user_id THEN
        RAISE EXCEPTION 'skill_identity_is_immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
REVOKE ALL ON FUNCTION public.immutable_skill_owner() FROM PUBLIC;

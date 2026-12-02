import { createContext, useContext } from 'react';

/**
 * True when comments are read-only for this viewer: a public-project visitor without a guest link
 * (anonymous, or signed in without membership), or a guest while guest commenting is blocked (paused,
 * past the feedback deadline, or the review closed). Comment, reply and reaction controls are hidden;
 * the server enforces the same rule.
 */
export const ViewOnlyContext = createContext(false);

export function useViewOnly(): boolean {
    return useContext(ViewOnlyContext);
}

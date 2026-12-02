import { createContext, useContext } from 'react';

/**
 * True for public-project visitors who opened a canvas without a guest link (anonymous, or signed in
 * without membership). They can browse the site and read comments, but have no guest identity, so every
 * write control (comment, reply, reaction, finish) is hidden. The server enforces the same rule.
 */
export const ViewOnlyContext = createContext(false);

export function useViewOnly(): boolean {
    return useContext(ViewOnlyContext);
}

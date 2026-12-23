import { Fragment, type ReactNode } from 'react';

export type Language = 'en' | 'bn';

/** Set by the server on <html lang>. Changing it reloads the page, so module constants may call tr() too. */
export const language: Language = document.documentElement.lang === 'bn' ? 'bn' : 'en';

let dictionary: Record<string, string> = {};

/** Runs before anything else is imported, so only Bangla readers download the dictionary. */
export async function loadLanguage() {
    if (language === 'bn') dictionary = (await import('./lang/bn.json')).default;
}

/** The English text is the key. {0}, {1}… are replaced by the values. */
export const tr = (text: string, ...values: (string | number | null | undefined)[]) =>
    (dictionary[text] ?? text).replace(/\{(\d+)\}/g, (match, index) => (Number(index) < values.length ? String(values[Number(index)] ?? '') : match));

/** Like tr(), for sentences that contain elements. A translation may put them in another order. */
export const tx = (text: string, ...nodes: ReactNode[]) =>
    (dictionary[text] ?? text).split(/(\{\d+\})/).map((part, index) => {
        const match = part.match(/^\{(\d+)\}$/);
        return <Fragment key={index}>{match ? nodes[Number(match[1])] : part}</Fragment>;
    });

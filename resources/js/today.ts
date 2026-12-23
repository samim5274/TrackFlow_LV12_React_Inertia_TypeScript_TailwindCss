/** Today's calendar date in the reporting timezone, as YYYY-MM-DD. */
export const iso = (timeZone: string) => new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());

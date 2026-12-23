/** All timezones the browser knows, plus the saved one in case the browser lacks it. */
export const timezones = (current: string) => [...new Set(['UTC', current, ...Intl.supportedValuesOf('timeZone')])];

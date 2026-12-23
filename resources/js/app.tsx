import './bootstrap';

import '../css/app.css';
import { loadLanguage } from './i18n';

loadLanguage().then(() => import('./main'));

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import { initTheme } from './composables/useTheme';
import '../css/app.css';

initTheme();

window.addEventListener('storage', (event) => {
    if (event.key === null || (event.key === 'studypilot_token' && event.oldValue !== event.newValue)) {
        window.location.reload();
    }
});

const app = createApp(App);
app.use(createPinia());
app.use(router);
app.mount('#app');

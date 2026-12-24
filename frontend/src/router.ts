import { createRouter, createWebHistory } from 'vue-router';

const EmptyRoute = {
  render: () => null,
};

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'overview', component: EmptyRoute },
    { path: '/bookmarks', name: 'bookmarks', component: EmptyRoute },
    { path: '/crashes', name: 'crashes', component: EmptyRoute },
    { path: '/account', name: 'account', component: EmptyRoute },
    { path: '/admin', name: 'admin', component: EmptyRoute },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
});

// Untimed setup validation only; never use this profile as benchmark evidence.
// The pinned workload's exported setup performs the original gzip, pagination,
// content-type and populated-page checks against BASE_URL.
export { setup } from './workload.js';

export const options = {
  vus: 1,
  iterations: 1,
  setupTimeout: '30s',
  maxRedirects: 0,
};

export default function () {
  // All validation is performed by the original workload's setup function.
}

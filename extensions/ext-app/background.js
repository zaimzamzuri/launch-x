// Minimal MV3 service worker: open the side panel when the toolbar icon is clicked.
// The dashboard is intentionally empty — no other logic lives here.
chrome.sidePanel
  .setPanelBehavior({ openPanelOnActionClick: true })
  .catch((error) => console.error(error));

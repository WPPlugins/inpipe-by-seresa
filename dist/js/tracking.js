
// InPipe Basic Tracking Script
window.initInPipeTracker = function(apiKey) {
  console.log('InPipe Tracker initialized with API key:', apiKey ? 'Present' : 'Missing');
  // Add your tracking functionality here
};

// Auto-initialize if config is available
if (window.inPipeConfig && window.inPipeConfig.apiKey) {
  window.initInPipeTracker(window.inPipeConfig.apiKey);
}

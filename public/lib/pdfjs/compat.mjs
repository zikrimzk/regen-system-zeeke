// PDF.js 5 assumes these; iOS before 18, and many Android browsers in use, lack them and the preview fails to load.
Promise.withResolvers ??= function withResolvers() {
  let resolve, reject;
  const promise = new this((done, fail) => { resolve = done; reject = fail; });
  return {promise, resolve, reject};
};
URL.parse ??= (url, base) => {
  try { return new URL(url, base); } catch { return null; }
};

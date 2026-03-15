// js/MetaGenerator.js

/**
 * MetaGenerator
 * Vanilla JS class for the meta description + keywords generator UI.
 *
 * Usage:
 *   const gen = new MetaGenerator({
 *     endpoint: '/api/generate-meta.php',
 *     formId:   'meta-generator-form',
 *   });
 *   gen.init();
 */

class MetaGenerator {

	#endpoint;
	#form;
	#blurbInput;
	#charCount;
	#submitBtn;
	#resultBox;
	#metaDescOutput;
	#metaDescCharCount;
	#keywordsOutput;
	#errorBox;
	#copyBtns;

	static #MAX_BLURB  = 2000;
	static #WARN_CHARS = 1800;

	constructor({ endpoint = '/api/generate-meta.php', formId = 'meta-generator-form' } = {}) {
		this.#endpoint = endpoint;
		this.#form     = document.getElementById(formId);

		if (!this.#form) {
			throw new Error(`MetaGenerator: form #${formId} not found`);
		}
	}

	init() {
		this.#blurbInput        = this.#form.querySelector('[data-meta="blurb"]');
		this.#charCount         = this.#form.querySelector('[data-meta="char-count"]');
		this.#submitBtn         = this.#form.querySelector('[data-meta="submit"]');
		this.#resultBox         = document.querySelector('[data-meta="results"]');
		this.#metaDescOutput    = document.querySelector('[data-meta="meta-description"]');
		this.#metaDescCharCount = document.querySelector('[data-meta="meta-desc-chars"]');
		this.#keywordsOutput    = document.querySelector('[data-meta="keywords"]');
		this.#errorBox          = document.querySelector('[data-meta="error"]');
		this.#copyBtns          = document.querySelectorAll('[data-meta-copy]');

		this.#blurbInput.addEventListener('input', () => this.#onBlurbInput());
		this.#form.addEventListener('submit', (e) => this.#onSubmit(e));
		this.#copyBtns.forEach(btn => btn.addEventListener('click', () => this.#onCopy(btn)));

		this.#updateCharCount();
	}

	// -----------------------------------------------------------------------
	// Private — event handlers
	// -----------------------------------------------------------------------

	#onBlurbInput() {
		this.#updateCharCount();
		this.#hideError();
	}

	async #onSubmit(e) {
		e.preventDefault();

		const blurb = this.#blurbInput.value.trim();

		if (!blurb) {
			this.#showError('Please enter a content blurb.');
			return;
		}

		if (blurb.length > MetaGenerator.#MAX_BLURB) {
			this.#showError(`Blurb must be ${MetaGenerator.#MAX_BLURB} characters or fewer.`);
			return;
		}

		this.#setLoading(true);
		this.#hideError();
		this.#hideResults();

		try {
			const data = await this.#fetchGenerate(blurb);
			this.#renderResults(data);
		} catch (err) {
			this.#showError(err.message || 'Something went wrong. Please try again.');
		} finally {
			this.#setLoading(false);
		}
	}

	#onCopy(btn) {
		const target = btn.dataset.metaCopy;
		let text     = '';

		if (target === 'meta-description') {
			text = this.#metaDescOutput.textContent.trim();
		} else if (target === 'keywords') {
			text = Array.from(this.#keywordsOutput.querySelectorAll('[data-meta="keyword"]'))
				.map(el => el.textContent.trim())
				.join(', ');
		}

		if (!text) return;

		navigator.clipboard.writeText(text).then(() => {
			const original = btn.textContent;
			btn.textContent = 'Copied!';
			btn.disabled    = true;
			setTimeout(() => {
				btn.textContent = original;
				btn.disabled    = false;
			}, 2000);
		});
	}

	// -----------------------------------------------------------------------
	// Private — API
	// -----------------------------------------------------------------------

	async #fetchGenerate(blurb) {
		const response = await fetch(this.#endpoint, {
			method:  'POST',
			headers: { 'Content-Type': 'application/json' },
			body:    JSON.stringify({ blurb }),
		});

		const json = await response.json();

		if (!response.ok || !json.success) {
			throw new Error(json.error || `Server error (${response.status})`);
		}

		return json.data;
	}

	// -----------------------------------------------------------------------
	// Private — UI helpers
	// -----------------------------------------------------------------------

	#updateCharCount() {
		const len = this.#blurbInput.value.length;

		if (this.#charCount) {
			this.#charCount.textContent = `${len} / ${MetaGenerator.#MAX_BLURB}`;
			this.#charCount.classList.toggle('text-warning', len >= MetaGenerator.#WARN_CHARS);
			this.#charCount.classList.toggle('text-danger',  len > MetaGenerator.#MAX_BLURB);
		}
	}

	#setLoading(loading) {
		this.#submitBtn.disabled = loading;
		this.#submitBtn.querySelector('[data-meta="btn-text"]').textContent = loading
			? 'Generating…'
			: 'Generate';
		this.#submitBtn.querySelector('[data-meta="btn-spinner"]')
			.classList.toggle('d-none', !loading);
	}

	#renderResults({ meta_description, keywords }) {
		this.#metaDescOutput.textContent = meta_description;

		if (this.#metaDescCharCount) {
			const len = meta_description.length;
			this.#metaDescCharCount.textContent = `${len} / 160 chars`;
			this.#metaDescCharCount.className   = len <= 160 ? 'text-success small' : 'text-danger small';
		}

		this.#keywordsOutput.innerHTML = '';
		keywords.forEach(kw => {
			const span       = document.createElement('span');
			span.dataset.meta = 'keyword';
			span.className    = 'badge bg-secondary me-1 mb-1';
			span.textContent  = kw;
			this.#keywordsOutput.appendChild(span);
		});

		this.#resultBox.classList.remove('d-none');
	}

	#hideResults() {
		if (this.#resultBox) this.#resultBox.classList.add('d-none');
	}

	#showError(message) {
		if (this.#errorBox) {
			this.#errorBox.textContent = message;
			this.#errorBox.classList.remove('d-none');
		}
	}

	#hideError() {
		if (this.#errorBox) this.#errorBox.classList.add('d-none');
	}

}

function generatePdf() {
    showSpinner();
    return fetch('/cvs/5/pdf');
}

function showSpinner() {
    document.body.classList.add('loading');
}

document.getElementById('generate-pdf').addEventListener('mouseenter', function () {});

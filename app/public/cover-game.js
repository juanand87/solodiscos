(() => {
    const game = document.querySelector('[data-cover-game]');
    if (!game) return;
    const find = name => game.querySelector('[data-game-' + name + ']');
    const image = find('image'), art = find('art'), options = find('options');
    const next = find('next'), album = find('album'), feedback = find('feedback'), clock = find('clock');
    let score = 0, total = 10, token, timer, answered = true, nextAction;
    let best = 0;
    const bestKey = 'solodiscos-cover-points-' + game.dataset.month;
    try { best = Math.max(0, Number(localStorage.getItem(bestKey)) || 0); } catch {}
    find('best').textContent = best;
    art.addEventListener('contextmenu', event => event.preventDefault());
    art.addEventListener('dragstart', event => event.preventDefault());

    async function post(action, data = {}) {
        const response = await fetch(game.dataset[action], {
            method:'POST', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':game.dataset.csrf},
            body:JSON.stringify(data),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'No pudimos continuar.');
        return result;
    }

    function updateScore(value) {
        score = value;
        find('score').textContent = score;
        if (score > best) {
            best = score;
            find('best').textContent = best;
            try { localStorage.setItem(bestKey, String(best)); } catch {}
        }
    }

    function finish(value, correct) {
        clearInterval(timer);
        updateScore(value);
        find('play').hidden = true;
        find('finish').hidden = false;
        find('result').textContent = score + ' puntos · ' + correct + ' de ' + total + ' portadas acertadas.';
    }

    function continueWith(label, action = show) {
        next.textContent = label;
        nextAction = action;
        next.hidden = false;
    }

    function resetQuestion() {
        clearInterval(timer);
        answered = true;
        image.hidden = true;
        image.onload = null;
        image.removeAttribute('src');
        art.classList.remove('is-revealed');
        image.alt = 'Portada por descubrir';
        next.hidden = true;
        album.hidden = true;
        options.replaceChildren();
        feedback.textContent = 'Cargando portada…';
        clock.textContent = '7 s';
        clock.classList.remove('is-urgent');
    }

    async function submit(choice) {
        if (answered) return;
        answered = true;
        clearInterval(timer);
        options.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const result = await post('answer', {token, choice});
            options.querySelectorAll('button').forEach((button, i) => {
                if (i === result.correctIndex) button.classList.add('is-correct');
                else if (i === choice) button.classList.add('is-wrong');
            });
            image.hidden = true;
            image.onload = () => { image.hidden = false; };
            image.alt = result.record.artist + ' — ' + result.record.title;
            art.classList.add('is-revealed');
            image.src = result.record.image;
            feedback.textContent = result.correct ? '¡Correcto! +' + result.earned + ' puntos.'
                : (result.earned < 0 ? '−50 puntos. ' : '¡Se acabó el tiempo! ') + 'Era ' + result.record.title + ' de ' + result.record.artist + '.';
            updateScore(result.score);
            find('progress').value = Number(find('progress').value) + 1;
            album.href = result.record.url;
            album.hidden = false;
            continueWith(Number(find('progress').value) === total ? 'Ver resultado →' : 'Siguiente portada →');
            next.focus();
        } catch (error) {
            feedback.textContent = error.message;
            continueWith('Continuar →');
        }
    }

    async function show() {
        resetQuestion();
        try {
            const round = await post('question');
            if (round.finished) { finish(round.score,round.correct); return; }
            total = round.total;
            find('round').textContent = 'Pregunta ' + round.index + ' de ' + total;
            find('progress').max = total;
            find('progress').value = round.index - 1;
            updateScore(round.score);
            if (round.unavailable) {
                feedback.textContent = 'Esta portada no está disponible.';
                continueWith('Saltar portada →');
                return;
            }
            token = round.token;
            round.choices.forEach((record, position) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.disabled = true;
                const letter = document.createElement('span');
                letter.className = 'game-option-letter';
                letter.textContent = String.fromCharCode(65 + position);
                const text = document.createElement('span');
                text.className = 'game-option-text';
                const title = document.createElement('strong');
                title.textContent = record.title;
                const artist = document.createElement('small');
                artist.textContent = record.artist;
                text.append(title, artist);
                button.append(letter, text);
                button.addEventListener('click', () => submit(position));
                options.append(button);
            });
            image.src = round.image;
            await image.decode();
            const timing = await post('begin',{token});
            image.hidden = false;
            feedback.textContent = '';
            answered = false;
            options.querySelectorAll('button').forEach(button => { button.disabled = false; });
            const deadline = performance.now() + timing.seconds * 1000;
            const tick = () => {
                const remaining = Math.max(0,deadline-performance.now());
                clock.textContent = Math.ceil(remaining/1000) + ' s';
                clock.classList.toggle('is-urgent',remaining <= 2000);
                if (remaining <= 0) submit(null);
            };
            timer = setInterval(tick,100);
            tick();
        } catch (error) {
            feedback.textContent = error.message;
            continueWith('Volver a intentar →');
        }
    }

    async function start() {
        resetQuestion();
        updateScore(0);
        find('finish').hidden = true;
        find('play').hidden = false;
        try {
            const result = await post('start');
            total = result.total;
            await show();
        } catch (error) {
            feedback.textContent = error.message;
            continueWith('Volver a intentar →',start);
        }
    }
    next.addEventListener('click', () => nextAction?.());
    find('replay').addEventListener('click', start);
    if (game.dataset.finished !== '') {
        total = Number(game.dataset.finishedTotal);
        finish(Number(game.dataset.finished),Number(game.dataset.finishedCorrect));
    }
    else if (game.dataset.browseRanking === '1') continueWith('Jugar',start);
    else start();
})();

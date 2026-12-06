import {useEffect,useState,useRef} from 'react';
import {api,fields,Metric} from './app.jsx';

export function Board({data,profile,child,run,load,busy}){
    const [group,setGroup] = useState('all'), [sentence,setSentence] = useState([]), [voice,setVoice] = useState(''), [stars,setStars] = useState(false);
    const playback = useRef(null);
    useEffect(() => () => {window.speechSynthesis?.cancel();playback.current?.pause();},[]);
    const cards = data.cards.filter(card => group === 'all' || (group === 'favorites' ? data.favorites.includes(card.id) : card.category_id === group));
    const words = sentence.map(card => card.spoken).join(' ');
    const phrase = words && words[0].toLocaleUpperCase('vi')+words.slice(1);
    function play(){
        const engine = window.speechSynthesis;
        engine?.cancel();
        playback.current?.pause();
        const done = () => {
            setVoice('Đã phát.');
            if(child) api('children/'+child+'/speech','POST',{}).catch(() => setVoice('Đã phát. Chưa lưu được lượt giao tiếp.'));
        };
        const tts = () => {
            if(!engine) {setVoice('Thiết bị này chưa hỗ trợ giọng đọc.');return;}
            const text = new SpeechSynthesisUtterance(phrase);
            text.lang = 'vi-VN'; text.rate = Number(profile?.voice_rate || .9);
            const voice = engine.getVoices().find(item => /^vi\b/i.test(item.lang));
            if(voice) text.voice = voice;
            setVoice(voice ? 'Đang phát…' : 'Chưa tìm thấy giọng tiếng Việt trên thiết bị.');
            text.onend = done;
            text.onerror = event => {if(!['canceled','interrupted'].includes(event.error)) setVoice('Không phát được giọng đọc.');};
            engine.speak(text);
        };
        if(sentence.length === 1 && sentence[0].audio){
            const audio = new Audio(sentence[0].audio);
            playback.current = audio; audio.onended = done; audio.play().catch(tts);
        } else tts();
    }
    function change(next){setSentence(next);setVoice('');}
    return <><section className="hero"><div><h1>Bảng giao tiếp của em</h1><p>Chọn thẻ để nói điều em muốn.</p></div><span aria-hidden="true">💬</span></section>
        <section className="panel sentence"><div><h2>Câu của em</h2><p aria-live="polite">{phrase || 'Em chưa chọn thẻ.'}</p></div>
            <div className="actions">
                <button className="primary" disabled={!sentence.length} onClick={play}>🔊 Phát câu</button>
                <button disabled={!sentence.length} onClick={() => change(sentence.slice(0,-1))}>Bỏ thẻ cuối</button>
                <button disabled={!sentence.length} onClick={() => change([])}>Xóa câu</button>
            </div><small role="status">{voice}</small>
        </section>
        <div className="between"><h2>Chọn thẻ giao tiếp</h2>{child && <button aria-pressed={stars} onClick={() => setStars(!stars)}>⭐ {stars ? 'Xong' : 'Chọn thẻ yêu thích'}</button>}</div>
        <div className="filters">{[{id:'all',name:'Tất cả',icon:'✦'},...data.categories,...(child ? [{id:'favorites',name:'Bộ thẻ của em',icon:'⭐'}] : [])].map(item =>
            <button key={item.id} aria-pressed={group === item.id} onClick={() => setGroup(item.id)}>{item.icon} {item.name}</button>)}</div>
        {!cards.length && <p>Chưa có thẻ trong bộ này.</p>}
        <div className="cards">{cards.map(card => <div key={card.id} className="tile" data-tone={data.categories.findIndex(category => category.id === card.category_id)%4}>
            <button className="card" disabled={sentence.length >= 20} onClick={() => change([...sentence,card])}>{card.image ? <img src={card.image} alt=""/> : <span aria-hidden="true">{card.icon}</span>}{card.label}</button>
            {stars && <button className="star" aria-label={'Yêu thích: '+card.label} aria-pressed={data.favorites.includes(card.id)} disabled={busy}
                onClick={() => run(async () => {await api('children/'+child+'/favorites/'+card.id,'PUT',{enabled:!data.favorites.includes(card.id)});await load();})}>{data.favorites.includes(card.id) ? '★' : '☆'}</button>}
        </div>)}</div>
        {sentence.length >= 20 && <p role="status">Câu đã có 20 thẻ.</p>}
    </>;
}

export function Schedule({child,caregiver,run,busy}){
    const [day,setDay] = useState(() => new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Bangkok'}).format(new Date()));
    const [items,setItems] = useState([]);
    const path = 'children/'+child+'/schedule';
    const read = () => api(path+'?day='+encodeURIComponent(day));
    useEffect(() => {let active = true;run(async () => {const rows = await read();if(active)setItems(rows);});return () => {active = false;};},[day]);
    const update = (url,method,input) => run(async () => {await api(url,method,input);setItems(await read());});
    return <><h1>Lịch trực quan</h1>
        <label className="date">Ngày<input type="date" value={day} disabled={busy} onChange={event => event.target.value && setDay(event.target.value)}/></label>
        <section className="panel">{items.length ? <ul className="rows">{items.map(item => <li key={item.id}>
            <span><strong>{item.at.slice(0,5)}</strong> {item.icon} {item.title}</span>
            <div className="actions"><button aria-pressed={Boolean(item.done)} disabled={busy} onClick={() => update(path+'/'+item.id,'PATCH',{done:!item.done})}>{item.done ? '✓ Đã xong' : 'Đánh dấu đã xong'}</button>
            {caregiver && <button disabled={busy} aria-label={'Xóa '+item.title} onClick={() => update(path+'/'+item.id,'DELETE')}>Xóa</button>}</div>
        </li>)}</ul> : <p>{busy ? 'Đang tải lịch…' : 'Ngày này chưa có hoạt động.'}</p>}</section>
        {caregiver && <section className="panel"><h2>Thêm hoạt động</h2>
            <form className="grid" onSubmit={event => {event.preventDefault();const form = event.currentTarget;const input = {...fields(event),day};run(async () => {await api(path,'POST',input);form.reset();setItems(await read());},'Đã thêm hoạt động.');}}>
                <label>Hoạt động<input name="title" maxLength="80" required/></label><label>Giờ<input type="time" name="at" required/></label>
                <label>Biểu tượng<input name="icon" defaultValue="📌" maxLength="16" required/></label><button className="primary" disabled={busy}>Thêm vào lịch</button>
            </form></section>}
    </>;
}

export function Practice({data,child,run,busy}){
    const [lesson,setLesson] = useState(null), [result,setResult] = useState(null);
    return <><h1>Cùng em luyện tập</h1>{!data.lessons.length && <p>Chưa có bài tập.</p>}
        <div className="filters">{data.lessons.map(item => <button key={item.id} disabled={busy} aria-pressed={lesson?.id === item.id} onClick={() => {setLesson(item);setResult(null);}}>{item.title}</button>)}</div>
        {lesson && <section className="panel"><h2>{lesson.prompt}</h2><div className="cards">{lesson.choices.map((choice,answer) => <button className="choice" key={choice} disabled={busy || result === true}
            onClick={() => run(async () => setResult((await api('children/'+child+'/lessons/'+lesson.id+'/attempts','POST',{answer})).correct))}>{choice}</button>)}</div>
            <p role="status">{result === true ? '🌟 Em chọn đúng rồi!' : result === false ? 'Em thử chọn hình khác nhé.' : ''}</p>
            {result && <button onClick={() => setResult(null)}>Chơi lại</button>}
        </section>}
    </>;
}

export function Progress({child,run}){
    const [data,setData] = useState(null);
    useEffect(() => {let active = true;run(async () => {const result = await api('children/'+child+'/progress');if(active)setData(result);});return () => {active = false;};},[child]);
    return <><h1>Tiến bộ của em</h1>{data && <>
        <h2>Hoạt động trong 7 ngày qua</h2><div className="metrics"><Metric label="Lượt phát câu" value={data.speech}/><Metric label="Lượt luyện tập" value={data.practice}/><Metric label="Lượt trả lời đúng" value={data.correct}/></div>
        <section className="panel"><h2>Lịch sử gần đây</h2>{data.history.length ? <ul className="rows">{data.history.map(item => <li key={item.id}>
            <span>{item.kind === 'speech' ? 'Phát câu' : item.success ? 'Luyện tập · Đúng' : 'Luyện tập · Thử lại'}</span><time dateTime={item.created_at}>{new Date(item.created_at).toLocaleString('vi-VN')}</time>
        </li>)}</ul> : <p>Chưa có hoạt động.</p>}</section>
    </>}</>;
}


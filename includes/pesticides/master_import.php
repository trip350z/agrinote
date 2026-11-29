<?php
declare(strict_types=1);

function pesticideMasterInput(array $input): array {
    $kind=$input['target']??'';
    if(!in_array($kind,['pesticide','weed'],true))throw new InvalidArgumentException('登録先を選択してください。');
    $number=$input['registration']??null;
    if(!is_int($number)||$number<1||$number>2147483647)throw new InvalidArgumentException('登録番号を確認してください。');
    $name=$input['name']??'';
    if(!is_string($name)||trim($name)===''||!mb_check_encoding($name,'UTF-8')||mb_strlen(trim($name),'UTF-8')>50||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new InvalidArgumentException('マスタ名は50文字以内で入力してください。');
    $dilution=$input['dilution']??null;
    if($dilution!==null&&(!is_int($dilution)||$dilution<1||$dilution>2147483647))throw new InvalidArgumentException('希釈倍率は正の整数か空欄にしてください。');
    $unit=$input['unit']??'';
    if(!in_array($unit,['','ml','g'],true))throw new InvalidArgumentException('単位を選択してください。');
    return ['target'=>$kind,'registration'=>$number,'name'=>trim($name),'dilution'=>$dilution,'unit'=>$unit];
}

function pesticideImportMaster(PDO $journal,PDO $source,array $data): array {
    $products=readRows($source,'product','SELECT %s FROM product WHERE registration_id = ? ORDER BY id',[$data['registration']]);
    if(!$products)throw new InvalidArgumentException('現在の農薬登録情報に製品がありません。検索し直してください。');
    if($data['target']==='weed'&&!array_filter($products,static fn($row)=>str_contains($row['用途']??'','除草')))throw new InvalidArgumentException('除草剤として登録されている製品を選択してください。');
    $isWeed=$data['target']==='weed';$table=$isWeed?'WEED_KILLER':'PESTICIDE';$pk=$isWeed?'WEED_ID':'PESTICIDE_ID';$nameField=$isWeed?'WEED_NAME':'PESTICIDE_NAME';
    for($attempt=0;$attempt<3;$attempt++){
        $journal->beginTransaction();
        try{
            $q=$journal->prepare("SELECT M.{$pk}, M.{$nameField} FROM PESTICIDE_MASTER_LINK L JOIN {$table} M ON M.{$pk}=L.{$pk} WHERE L.MASTER_KIND=? AND L.REG_NUMBER=?");$q->execute([$data['target'],$data['registration']]);$existing=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
            if($existing){$journal->commit();return ['id'=>(int)$existing[0],'name'=>$existing[1],'target'=>$data['target'],'existing'=>true];}
            $q=$journal->query("SELECT {$pk},{$nameField} FROM {$table} ORDER BY {$pk}");$rows=$q->fetchAll(PDO::FETCH_NUM);$q->closeCursor();$found=null;$max=0;
            foreach($rows as $row){$max=max($max,(int)$row[0]);if($found===null&&normalize(trim($row[1]))===normalize($data['name']))$found=$row;}
            $id=$found?(int)$found[0]:$max+1;
            if($id>2147483647)throw new InvalidArgumentException('マスタIDの上限に達しました。');
            if(!$found){$q=$journal->prepare("INSERT INTO {$table} ({$pk},{$nameField},DILUTION,UNIT) VALUES (?,?,?,?)");$q->execute([$id,$data['name'],$data['dilution'],$data['unit']===''?null:$data['unit']]);}
            $q=$journal->prepare('INSERT INTO PESTICIDE_MASTER_LINK (MASTER_KIND,REG_NUMBER,PESTICIDE_ID,WEED_ID) VALUES (?,?,?,?)');
            $q->execute([$data['target'],$data['registration'],$isWeed?null:$id,$isWeed?$id:null]);
            $journal->commit();return ['id'=>$id,'name'=>$found?$found[1]:$data['name'],'target'=>$data['target'],'existing'=>(bool)$found];
        }catch(Throwable $e){if($journal->inTransaction())$journal->rollBack();if($e instanceof PDOException&&in_array((string)$e->getCode(),['23000','40001'],true)&&$attempt<2)continue;throw $e;}
    }
    throw new RuntimeException('登録が競合しました。再実行してください。');
}

<?php namespace October\Test\Tests;

use PluginTestCase;
use ApplicationException;
use October\Test\Models\City;
use October\Test\Models\Post;
use October\Test\Models\Role;
use October\Test\Models\User;
use October\Test\Models\Phone;
use October\Test\Models\Review;
use October\Test\Models\Person;
use October\Test\Models\Comment;
use October\Test\Models\Country;
use October\Test\Models\Gallery;
use October\Test\Models\Location;
use October\Test\Models\Attribute;
use October\Test\Controllers\Cities;
use October\Test\Controllers\People;
use October\Test\Controllers\Phones;
use October\Test\Controllers\Users;
use October\Test\Controllers\Posts;
use October\Test\Controllers\Countries;
use October\Test\Controllers\Galleries;
use Backend\Models\User as BackendUser;
use Backend\Behaviors\RelationController;

/**
 * RelationScopeTest checks the relation manager resolves records through the relation being managed, for every relation type.
 */
class RelationScopeTest extends PluginTestCase
{
    /**
     * @var bool useTransactions isolates each test with a database transaction
     */
    protected $useTransactions = true;

    /**
     * @var string sessionKey binds records to an unsaved parent.
     */
    protected $sessionKey = 'relation-scope-test';

    /**
     * setUp signs in a superuser, since the relation widgets load preferences for the current user.
     */
    public function setUp(): void
    {
        parent::setUp();

        $superUser = new BackendUser;
        $superUser->login = 'tester';
        $superUser->is_superuser = true;

        $this->actingAs($superUser);
    }

    /**
     * tearDown clears the postback between tests.
     */
    public function tearDown(): void
    {
        request()->request->replace();

        parent::tearDown();
    }

    //
    // Has Many
    //

    /**
     * testHasManyUpdatesRelatedRecord checks a related comment opens and saves through its manage form.
     */
    public function testHasManyUpdatesRelatedRecord()
    {
        $post = $this->makePost('Post');
        $comment = $this->makeComment('Comment', $post);

        $relation = $this->makeRelation(new Posts, $post, 'comments', [
            'manage_id' => $comment->id,
            'Comment' => ['name' => 'Renamed Comment'],
        ]);

        $this->assertManageModel($comment, $relation);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Comment', Comment::find($comment->id)->name);
    }

    /**
     * testHasManyRejectsUnrelatedRecord checks a comment of another post cannot be opened.
     */
    public function testHasManyRejectsUnrelatedRecord()
    {
        $post = $this->makePost('Post');
        $otherComment = $this->makeComment('Other Comment', $this->makePost('Other Post'));

        $this->expectException(ApplicationException::class);

        $this->makeRelation(new Posts, $post, 'comments', ['manage_id' => $otherComment->id]);
    }

    /**
     * testHasManyDeletesRelatedRecords checks every checked comment is deleted and unrelated ones are skipped.
     */
    public function testHasManyDeletesRelatedRecords()
    {
        $post = $this->makePost('Post');
        $first = $this->makeComment('First', $post);
        $second = $this->makeComment('Second', $post);
        $other = $this->makeComment('Other', $this->makePost('Other Post'));

        $relation = $this->makeRelation(new Posts, $post, 'comments', [
            'checked' => [$first->id, $second->id, $other->id],
        ]);

        $relation->onRelationManageDelete();

        $this->assertNull(Comment::find($first->id));
        $this->assertNull(Comment::find($second->id));
        $this->assertNotNull(Comment::find($other->id));
    }

    /**
     * testHasManyRemovesRelatedRecords checks a removed comment is detached from the post.
     */
    public function testHasManyRemovesRelatedRecords()
    {
        $post = $this->makePost('Post');
        $comment = $this->makeComment('Comment', $post);

        $relation = $this->makeRelation(new Posts, $post, 'comments', ['checked' => [$comment->id]]);
        $relation->onRelationManageRemove();

        $this->assertNull(Comment::find($comment->id)->post_id);
    }

    /**
     * testHasManyAddsExistingRecord checks a comment that is not yet related can still be added.
     */
    public function testHasManyAddsExistingRecord()
    {
        $post = $this->makePost('Post');
        $comment = $this->makeComment('Loose Comment');

        $relation = $this->makeRelation(new Posts, $post, 'comments', ['record_id' => $comment->id]);
        $relation->onRelationManageAdd();

        $this->assertEquals($post->id, Comment::find($comment->id)->post_id);
    }

    /**
     * testHasManyUpdatesRecordBoundInSession checks a comment bound to an unsaved post can be managed.
     */
    public function testHasManyUpdatesRecordBoundInSession()
    {
        $post = new Post;
        $comment = $this->makeComment('Pending Comment');
        $post->comments()->add($comment, $this->sessionKey);

        $relation = $this->makeRelation(new Posts, $post, 'comments', [
            '_session_key' => $this->sessionKey,
            'manage_id' => $comment->id,
            'Comment' => ['name' => 'Renamed Pending'],
        ]);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Pending', Comment::find($comment->id)->name);
    }

    /**
     * testHasManyIgnoresRecordBoundInSessionOutsideScope checks a bound comment hidden by the relation scope is treated like the list treats it.
     */
    public function testHasManyIgnoresRecordBoundInSessionOutsideScope()
    {
        $post = new Post;
        $hidden = $this->makeComment('Hidden Comment');
        $hidden->is_visible = false;
        $hidden->forceSave();
        $post->comments()->add($hidden, $this->sessionKey);

        $this->expectException(ApplicationException::class);

        $this->makeRelation(new Posts, $post, 'comments', [
            '_session_key' => $this->sessionKey,
            'manage_id' => $hidden->id,
        ]);
    }

    /**
     * testHasManyWithStructureUpdatesRelatedRecord checks a related location in a tree relation saves through its manage form.
     */
    public function testHasManyWithStructureUpdatesRelatedRecord()
    {
        $city = $this->makeCity('City', $this->makeCountry('Country'));
        $location = $this->makeLocation('Location', $city);

        $relation = $this->makeRelation(new Cities, $city, 'locations', [
            'manage_id' => $location->id,
            'Location' => ['name' => 'Renamed Location'],
        ]);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Location', Location::find($location->id)->name);
    }

    //
    // Belongs To Many
    //

    /**
     * testBelongsToManyUpdatesRelatedRecord checks a related role opens and saves through its manage form.
     */
    public function testBelongsToManyUpdatesRelatedRecord()
    {
        $role = $this->makeRole('Role');
        $user = $this->makeUser('user', [$role]);

        $relation = $this->makeRelation(new Users, $user, 'roles', [
            'manage_id' => $role->id,
            'Role' => ['name' => 'Renamed Role'],
        ]);

        $this->assertManageModel($role, $relation);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Role', Role::find($role->id)->name);
    }

    /**
     * testBelongsToManyRejectsUnrelatedRecord checks a role of another user cannot be opened.
     */
    public function testBelongsToManyRejectsUnrelatedRecord()
    {
        $user = $this->makeUser('user', [$this->makeRole('Own Role')]);
        $otherRole = $this->makeRole('Other Role');

        $this->expectException(ApplicationException::class);

        $this->makeRelation(new Users, $user, 'roles', ['manage_id' => $otherRole->id]);
    }

    /**
     * testBelongsToManyDeletesRelatedRecords checks every checked role is deleted.
     */
    public function testBelongsToManyDeletesRelatedRecords()
    {
        $first = $this->makeRole('First');
        $second = $this->makeRole('Second');
        $user = $this->makeUser('user', [$first, $second]);

        $relation = $this->makeRelation(new Users, $user, 'roles', ['checked' => [$first->id, $second->id]]);
        $relation->onRelationManageDelete();

        $this->assertNull(Role::find($first->id));
        $this->assertNull(Role::find($second->id));
    }

    /**
     * testBelongsToManyRemovesAndAddsRecords checks roles can be detached and attached.
     */
    public function testBelongsToManyRemovesAndAddsRecords()
    {
        $oldRole = $this->makeRole('Old Role');
        $newRole = $this->makeRole('New Role');
        $user = $this->makeUser('user', [$oldRole]);

        $relation = $this->makeRelation(new Users, $user, 'roles', ['checked' => [$oldRole->id]]);
        $relation->onRelationManageRemove();

        $relation = $this->makeRelation(new Users, $user, 'roles', ['record_id' => $newRole->id]);
        $relation->onRelationManageAdd();

        $this->assertEquals([$newRole->id], User::find($user->id)->roles()->pluck('october_test_roles.id')->all());
        $this->assertNotNull(Role::find($oldRole->id));
    }

    /**
     * testBelongsToManyWithSortablePivotOpensRecordBoundInSession checks a deferred country on a sortable pivot with conditions can be managed.
     */
    public function testBelongsToManyWithSortablePivotOpensRecordBoundInSession()
    {
        $gallery = $this->makeGallery('GALLERY');
        $country = $this->makeCountry('Country');
        $gallery->countries()->add($country, $this->sessionKey);

        $relation = $this->makeRelation(new Galleries, $gallery, 'countries', [
            '_session_key' => $this->sessionKey,
            'manage_id' => $country->id,
        ]);

        $this->assertManageModel($country, $relation);
    }

    /**
     * testPivotRelationDeletesRelatedRecords checks a pivot relation deletes the checked roles.
     */
    public function testPivotRelationDeletesRelatedRecords()
    {
        $role = $this->makeRole('Role');
        $user = $this->makeUser('user', [$role]);

        $relation = $this->makeRelation(new Users, $user, 'roles_pivot', ['checked' => [$role->id]]);
        $relation->onRelationManageDelete();

        $this->assertNull(Role::find($role->id));
    }

    /**
     * testIncrementingPivotDeletesEveryCheckedRecord checks a pivot model relation deletes each checked pivot row.
     */
    public function testIncrementingPivotDeletesEveryCheckedRecord()
    {
        $first = $this->makeRole('First');
        $second = $this->makeRole('Second');
        $user = $this->makeUser('user', [$first, $second]);
        $pivotIds = \Db::table('october_test_users_roles')->where('user_id', $user->id)->pluck('id')->all();

        $relation = $this->makeRelation(new Users, $user, 'roles_pivot_model', ['checked' => $pivotIds]);
        $relation->onRelationManageDelete();

        $this->assertNull(Role::find($first->id));
        $this->assertNull(Role::find($second->id));
    }

    //
    // Morph To Many
    //

    /**
     * testMorphToManyOpensAndUnlinksRelatedRecord checks a related gallery opens and can be detached.
     */
    public function testMorphToManyOpensAndUnlinksRelatedRecord()
    {
        $post = $this->makePost('Post');
        $gallery = $this->makeGallery('GALLERY');
        $post->galleries()->attach($gallery->id);

        $relation = $this->makeRelation(new Posts, $post, 'galleries', ['manage_id' => $gallery->id]);
        $this->assertManageModel($gallery, $relation);

        $relation = $this->makeRelation(new Posts, $post, 'galleries', ['checked' => [$gallery->id]]);
        $relation->onRelationManageRemove();

        $this->assertEquals(0, Post::find($post->id)->galleries()->count());
    }

    /**
     * testMorphedByManyOpensRelatedRecord checks a post attached to a gallery resolves through the inverse morph relation.
     */
    public function testMorphedByManyOpensRelatedRecord()
    {
        $gallery = $this->makeGallery('GALLERY');
        $post = $this->makePost('Post');
        $gallery->posts()->attach($post->id);

        $relation = $this->makeRelation(new Galleries, $gallery, 'posts', ['manage_id' => $post->id]);

        $this->assertManageModel($post, $relation);
    }

    /**
     * testMorphedByManyOpensRecordBoundInSession checks a post bound to an unsaved gallery resolves through the inverse morph relation.
     */
    public function testMorphedByManyOpensRecordBoundInSession()
    {
        $gallery = new Gallery;
        $post = $this->makePost('Post');
        $gallery->posts()->add($post, $this->sessionKey);

        $relation = $this->makeRelation(new Galleries, $gallery, 'posts', [
            '_session_key' => $this->sessionKey,
            'manage_id' => $post->id,
        ]);

        $this->assertManageModel($post, $relation);
    }

    //
    // Belongs To
    //

    /**
     * testBelongsToUpdatesRelatedRecord checks the related status opens and saves through its manage form.
     */
    public function testBelongsToUpdatesRelatedRecord()
    {
        $status = $this->makeStatus('Draft');
        $post = $this->makePost('Post', $status);

        $relation = $this->makeRelation(new Posts, $post, 'status', [
            'manage_id' => $status->id,
            'Attribute' => ['name' => 'Renamed Status'],
        ]);

        $this->assertManageModel($status, $relation);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Status', Attribute::find($status->id)->name);
    }

    /**
     * testBelongsToLinksRecordThatIsNotRelated checks linking still finds a record outside the relation.
     */
    public function testBelongsToLinksRecordThatIsNotRelated()
    {
        $post = $this->makePost('Post', $this->makeStatus('Draft'));
        $published = $this->makeStatus('Published');

        $relation = $this->makeRelation(new Posts, $post, 'status', ['record_id' => $published->id]);
        $relation->onRelationManageAdd();

        $this->assertEquals($published->id, Post::find($post->id)->status_id);
    }

    /**
     * testBelongsToWithCustomKeyOpensRelatedRecord checks a belongs to relation using a custom foreign key resolves its record.
     */
    public function testBelongsToWithCustomKeyOpensRelatedRecord()
    {
        $country = $this->makeCountry('Country');
        $city = $this->makeCity('City', $country);

        $relation = $this->makeRelation(new Cities, $city, 'country', ['manage_id' => $country->id]);

        $this->assertManageModel($country, $relation);
    }

    /**
     * testBelongsToOpensRecordBoundInSession checks a person linked to an unsaved phone can be managed.
     */
    public function testBelongsToOpensRecordBoundInSession()
    {
        $phone = new Phone;
        $person = $this->makePerson('Person');
        $phone->person()->add($person, $this->sessionKey);

        $relation = $this->makeRelation(new Phones, $phone, 'person', [
            '_session_key' => $this->sessionKey,
            'manage_id' => $person->id,
        ]);

        $this->assertManageModel($person, $relation);
    }

    //
    // Has One and Morph One
    //

    /**
     * testHasOneUpdatesAndUnlinksRelatedRecord checks the related phone saves through its manage form and can be unlinked.
     */
    public function testHasOneUpdatesAndUnlinksRelatedRecord()
    {
        $person = $this->makePerson('Person');
        $phone = $this->makePhone('Phone', $person);

        $relation = $this->makeRelation(new People, $person, 'phone', [
            'manage_id' => $phone->id,
            'Phone' => ['name' => 'Renamed Phone'],
        ]);

        $relation->onRelationManageUpdate();
        $this->assertEquals('Renamed Phone', Phone::find($phone->id)->name);

        $relation = $this->makeRelation(new People, $person, 'phone', ['record_id' => $phone->id]);
        $relation->onRelationManageRemove();

        $this->assertNull(Phone::find($phone->id)->person_id);
    }

    /**
     * testMorphOneOpensRelatedRecord checks the related review resolves through the morph relation.
     */
    public function testMorphOneOpensRelatedRecord()
    {
        $post = $this->makePost('Post');
        $review = $this->makeReview($post);

        $relation = $this->makeRelation(new Posts, $post, 'review', ['manage_id' => $review->id]);

        $this->assertManageModel($review, $relation);
    }

    /**
     * testHasManyThroughOpensRelatedRecord checks a post reached through users of a country resolves its record.
     */
    public function testHasManyThroughOpensRelatedRecord()
    {
        $country = $this->makeCountry('Country');
        $user = $this->makeUser('user', [], $country);
        $post = $this->makePost('Post', null, $user);

        $relation = $this->makeRelation(new Countries, $country, 'posts', ['manage_id' => $post->id]);

        $this->assertManageModel($post, $relation);
    }

    //
    // Nested Relations
    //

    /**
     * testNestedParentOutsideRelationIsIgnored checks a nested manager cannot be pointed at a parent the record is not related to.
     */
    public function testNestedParentOutsideRelationIsIgnored()
    {
        $otherCountry = $this->makeCountry('Other Country');
        $city = $this->makeCity('Own City', $this->makeCountry('Own Country'));
        $otherCity = $this->makeCity('Other City', $otherCountry);

        $this->expectException(ApplicationException::class);

        // The chain is left out so the parent is only resolved from the manage IDs
        $this->makeRelation(new Cities, $city, 'country[cities]', [
            '_relation_extra_config' => json_encode(['manageIds' => ['country' => $otherCountry->id]]),
            'manage_id' => $otherCity->id,
        ]);
    }

    /**
     * testNestedParentOutsideRelationIsIgnoredInChain checks the same parent is rejected when it is included in the chain.
     */
    public function testNestedParentOutsideRelationIsIgnoredInChain()
    {
        $otherCountry = $this->makeCountry('Other Country');
        $city = $this->makeCity('Own City', $this->makeCountry('Own Country'));
        $otherCity = $this->makeCity('Other City', $otherCountry);

        $this->expectException(ApplicationException::class);

        $this->makeRelation(new Cities, $city, 'country[cities]', [
            '_relation_extra_config' => json_encode([
                'chain' => ['country'],
                'manageIds' => ['country' => $otherCountry->id],
            ]),
            'manage_id' => $otherCity->id,
        ]);
    }

    /**
     * testNestedParentInRelationIsManaged checks a nested manager still works for the record's own parent.
     */
    public function testNestedParentInRelationIsManaged()
    {
        $ownCountry = $this->makeCountry('Own Country');
        $city = $this->makeCity('Own City', $ownCountry);
        $siblingCity = $this->makeCity('Sibling City', $ownCountry);

        $relation = $this->makeRelation(new Cities, $city, 'country[cities]', [
            '_relation_extra_config' => json_encode([
                'chain' => ['country'],
                'manageIds' => ['country' => $ownCountry->id],
            ]),
            'manage_id' => $siblingCity->id,
            'City' => ['name' => 'Renamed Sibling'],
        ]);

        $relation->onRelationManageUpdate();

        $this->assertEquals('Renamed Sibling', City::find($siblingCity->id)->name);
    }

    /**
     * testNestedParentBoundInSessionIsManaged checks a nested manager works for a parent linked to an unsaved record.
     */
    public function testNestedParentBoundInSessionIsManaged()
    {
        $country = $this->makeCountry('Linked Country');
        $countryCity = $this->makeCity('Country City', $country);
        $city = new City;
        $city->country()->add($country, $this->sessionKey);

        $relation = $this->makeRelation(new Cities, $city, 'country[cities]', [
            '_relation_extra_config' => json_encode([
                'chain' => ['country'],
                'manageIds' => ['country' => $country->id],
                'sessionKeys' => ['country' => [$this->sessionKey, $this->sessionKey]],
            ]),
            'manage_id' => $countryCity->id,
        ]);

        $this->assertManageModel($countryCity, $relation);
    }

    /**
     * testNestedTrashedChildOpensThroughFormQuery checks a deleted child comment opens through the controller's form query hook.
     */
    public function testNestedTrashedChildOpensThroughFormQuery()
    {
        $post = $this->makePost('Post');
        $comment = $this->makeComment('Parent Comment', $post);
        $child = $this->makeComment('Deleted Reply');
        $child->parent_comment_id = $comment->id;
        $child->forceSave();
        $child->delete();

        $relation = $this->makeRelation(new Posts, $post, 'comments[child_comments]', [
            '_relation_extra_config' => json_encode([
                'chain' => ['comments'],
                'manageIds' => ['comments' => $comment->id],
            ]),
            'manage_id' => $child->id,
        ]);

        $this->assertManageModel($child, $relation);
    }

    //
    // Helpers
    //

    /**
     * makeRelation initializes the relation behavior of a controller for a parent model and field with the given postback.
     */
    protected function makeRelation($controller, $model, string $field, array $postback): RelationController
    {
        request()->request->replace();
        request()->setMethod('POST');
        request()->request->add(['_relation_field' => $field] + $postback);

        $relation = $controller->asExtension('RelationController');
        $relation->initRelation($model, $field);

        return $relation;
    }

    /**
     * assertManageModel checks the manage form resolved the expected record.
     */
    protected function assertManageModel($expected, RelationController $relation): void
    {
        $manageModel = self::getProtectedProperty($relation, 'manageModel');

        $this->assertInstanceOf(get_class($expected), $manageModel);
        $this->assertEquals($expected->getKey(), $manageModel->getKey());
    }

    /**
     * makePost saves a post with an optional status and author.
     */
    protected function makePost(string $name, ?Attribute $status = null, ?User $user = null): Post
    {
        $post = new Post;
        $post->name = $name;
        $post->status_id = $status?->id;
        $post->user_id = $user?->id;
        $post->forceSave();

        return Post::find($post->id);
    }

    /**
     * makeComment saves a visible comment, optionally on a post.
     */
    protected function makeComment(string $name, ?Post $post = null): Comment
    {
        $comment = new Comment;
        $comment->name = $name;
        $comment->is_visible = true;
        $comment->post_id = $post?->id;
        $comment->forceSave();

        return Comment::find($comment->id);
    }

    /**
     * makeRole saves a role.
     */
    protected function makeRole(string $name): Role
    {
        $role = new Role;
        $role->name = $name;
        $role->save();

        return $role;
    }

    /**
     * makeUser saves a user with roles and an optional country, skipping validation of its required attachments.
     */
    protected function makeUser(string $username, array $roles = [], ?Country $country = null): User
    {
        $user = new User;
        $user->username = $username;
        $user->country_id = $country?->id;
        $user->forceSave();

        if ($roles) {
            $user->roles()->attach(array_map(fn ($role) => $role->id, $roles));
        }

        return User::find($user->id);
    }

    /**
     * makeGallery saves a gallery, skipping validation of its scheduling fields.
     */
    protected function makeGallery(string $title): Gallery
    {
        $gallery = new Gallery;
        $gallery->title = $title;
        $gallery->forceSave();

        return Gallery::find($gallery->id);
    }

    /**
     * makeCountry saves a country.
     */
    protected function makeCountry(string $name): Country
    {
        $country = new Country;
        $country->name = $name;
        $country->save();

        return $country;
    }

    /**
     * makeCity saves a city in a country.
     */
    protected function makeCity(string $name, Country $country): City
    {
        $city = new City;
        $city->name = $name;
        $city->country = $country;
        $city->save();

        return City::find($city->id);
    }

    /**
     * makeLocation saves a location in a city.
     */
    protected function makeLocation(string $name, City $city): Location
    {
        $location = new Location;
        $location->name = $name;
        $location->city_id = $city->id;
        $location->save();

        return Location::find($location->id);
    }

    /**
     * makeStatus saves a post status attribute.
     */
    protected function makeStatus(string $name): Attribute
    {
        $status = new Attribute;
        $status->name = $name;
        $status->type = 'general.status';
        $status->save();

        return Attribute::find($status->id);
    }

    /**
     * makePerson saves a person.
     */
    protected function makePerson(string $name): Person
    {
        $person = new Person;
        $person->name = $name;
        $person->forceSave();

        return Person::find($person->id);
    }

    /**
     * makePhone saves an active phone for a person.
     */
    protected function makePhone(string $name, Person $person): Phone
    {
        $phone = new Phone;
        $phone->name = $name;
        $phone->is_active = true;
        $phone->person_id = $person->id;
        $phone->forceSave();

        return Phone::find($phone->id);
    }

    /**
     * makeReview saves a review of a post, skipping validation of its breakdown.
     */
    protected function makeReview(Post $post): Review
    {
        $review = new Review;
        $review->feature_color = '#ffffff';
        $review->product_type = Post::class;
        $review->product_id = $post->id;
        $review->forceSave();

        return Review::find($review->id);
    }
}
